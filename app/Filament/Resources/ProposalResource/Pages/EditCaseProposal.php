<?php

namespace App\Filament\Resources\ProposalResource\Pages;

use App\Actions\ServiceCases\EditCase;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Support\FormErrors;
use App\Models\ServiceCase;
use App\Services\PlannedMode;
use App\Services\ServiceCases\CaseImpact;
use App\Services\ServiceCases\RevisionConfirmation;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditCaseProposal extends EditProposal
{
    #[Locked]
    public int $version;

    #[Locked]
    public int $baseId;

    #[Locked]
    public ?array $revisionNotice = null;

    private ?string $confirmedEdit = null;

    private ?string $revisionReason = null;

    public function confirmRevisionAction(): Action
    {
        $notice = $this->revisionNotice;

        return Action::make('confirmRevision')->requiresConfirmation()
            ->authorize(fn () => $this->revisionNotice && Gate::allows('revise', $this->getRecord()))
            ->modalHeading(match (true) {
                (bool) ($notice['delete'] ?? false) => 'Excluir este item?',
                (bool) ($notice['order'] ?? false) => 'A alteração afeta a proposta e a OS',
                default => 'Esta alteração exige uma nova revisão da proposta',
            })
            ->modalDescription(($notice['proposal'] ?? false)
                ? 'A revisão '.$notice['nextRevision'].' será criada como rascunho. A versão emitida ficará no histórico.'
                : 'O item será retirado da ficha e os totais serão atualizados.')
            ->modalContent(fn () => view('filament.service-cases.revision-notice', $this->revisionNotice))
            ->color(($notice['delete'] ?? false) ? 'danger' : 'primary')
            ->schema(($notice['proposal'] ?? false) ? [
                Textarea::make('reason')->label('Motivo da revisão')->required()->rows(2)->maxLength(10000),
            ] : [])
            ->modalSubmitActionLabel(match (true) {
                ! ($notice['proposal'] ?? false) => 'Excluir item',
                (bool) ($notice['delete'] ?? false) => 'Excluir e criar revisão',
                default => 'Salvar e criar revisão',
            })
            ->modalCancelActionLabel('Continuar editando')
            ->action(function (array $data) {
                $notice = $this->revisionNotice;
                $this->confirmedEdit = $notice['signature'];
                $this->revisionReason = $data['reason'] ?? null;
                try {
                    if ($this->caseItemsOnly) {
                        $this->persistCaseItem($notice['key'], $notice['delete'], $notice['return']);
                    } else {
                        $this->afterProposalSave = $notice['destination'];
                        $this->save();
                    }
                } finally {
                    $this->confirmedEdit = null;
                    $this->revisionReason = null;
                    $this->revisionNotice = null;
                }
            });
    }

    protected function authorizeAccess(): void
    {
        abort_unless(ServiceCase::navigation(), 403);
        Gate::authorize('revise', $this->getRecord());
    }

    public function getSubheading(): ?string
    {
        return 'Ao confirmar as alterações, você cria uma revisão em rascunho. A versão emitida fica no histórico.';
    }

    public function getTitle(): string
    {
        return 'Editar atendimento #'.$this->serviceCase()->display_number;
    }

    private function serviceCase(): ServiceCase
    {
        return ServiceCase::whereProposalId($this->record->id)->sole();
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $case = $this->serviceCase();
        $base = $this->record->currentRevision;
        $this->baseId = $base->id;
        $this->version = $case->version;
        abort_if($this->record->draftRevision, 409);
        if ($this->proposalCaseId && $case->customer_request_id && CustomerRequestResource::canViewAny()) {
            $this->originRequestId = $this->record->customerRequests()->value('customer_requests.id');
        }
        $data = ['customer_id' => $case->customer_id] + CaseImpact::commercial($base, $case->commercial_changes['data'] ?? null);
        $data['notes'] = $base->draftNotes($data['notes']);
        if (($fields = $this->caseFields($data)) !== null) {
            return $fields;
        }
        foreach ($data['items'] as &$item) {
            $item['kind'] = $item['asset_id'] ? 'asset' : ($item['asset_type_id'] ? 'type' : 'none');
            $item['quantity'] = rtrim(rtrim($item['quantity'], '0'), '.');
        }

        return $data;
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label($this->returnToProposal ? 'Salvar e voltar à proposta' : 'Salvar alterações');
    }

    protected function getSavedNotificationTitle(): string
    {
        return 'Atendimento atualizado';
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            app(EditCase::class)->commercial(auth()->user(), $this->serviceCase()->id, $this->version, $this->baseId, PlannedMode::changeDefault($this->proposalInput($data), $this->proposalBaseline['default_mode'] ?? null), $this->confirmedEdit, $this->deletingItem, $this->revisionReason);

            return $record;
        } catch (RevisionConfirmation $notice) {
            if ($this->confirmedEdit) {
                throw ValidationException::withMessages(['data.items' => 'Os dados mudaram. Confira as alterações e salve novamente.']);
            }
            $this->revisionNotice = [
                'key' => $this->savingItemKey, 'delete' => $this->deletingItem,
                'signature' => $notice->signature, 'order' => $notice->order, 'proposal' => $notice->proposal,
                'nextRevision' => sprintf('%02d', $record->currentRevision->revision_no + 1),
                'changes' => $notice->changes, 'destination' => $this->afterProposalSave, 'return' => $this->returnAfterItemSave,
            ];
            if ($this->deletingItem) {
                $this->replaceMountedAction('confirmRevision');
            } else {
                $this->mountAction('confirmRevision');
            }
            $this->halt();
        } catch (ValidationException $e) {
            if (isset($e->errors()['revision'])) {
                Notification::make()->danger()->persistent()->title('Confira o atendimento')->body($e->getMessage())->send();
                $this->halt();
            }
            throw FormErrors::forSchema($e, $this->form);
        }
    }

    protected function getRedirectUrl(): string
    {
        if ($this->proposalCaseId || $this->returnToProposal) {
            return $this->proposalTabUrl($this->afterProposalSave);
        }

        return ServiceCaseResource::forSource($this->record, $this->caseTab);
    }
}
