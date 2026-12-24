<?php

namespace App\Filament\Resources\ProposalResource\Pages;

use App\Actions\ServiceCases\EditCase;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Support\FormErrors;
use App\Models\ServiceCase;
use App\Services\PlannedMode;
use App\Services\ServiceCases\CaseImpact;
use App\Services\ServiceCases\RevisionConfirmation;
use Filament\Actions\Action;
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

    public function confirmRevisionAction(): Action
    {
        $notice = $this->revisionNotice;

        return Action::make('confirmRevision')->requiresConfirmation()
            ->authorize(fn () => $this->revisionNotice && Gate::allows('revise', $this->getRecord()))
            ->modalHeading(match (true) {
                (bool) ($notice['delete'] ?? false) => 'Excluir este item?',
                (bool) ($notice['order'] ?? false) => 'A alteração afeta a proposta e a OS',
                default => 'A proposta precisará de revisão',
            })
            ->modalDescription('Confira as alterações antes de salvar.')
            ->modalContent(fn () => view('filament.service-cases.revision-notice', $this->revisionNotice))
            ->color(($notice['delete'] ?? false) ? 'danger' : 'primary')
            ->modalSubmitActionLabel(($notice['delete'] ?? false) ? 'Excluir item' : 'Confirmar e salvar')
            ->modalCancelActionLabel('Continuar editando')
            ->action(function () {
                $notice = $this->revisionNotice;
                $this->confirmedEdit = $notice['signature'];
                try {
                    if ($this->caseItemsOnly) {
                        $this->persistCaseItem($notice['key'], $notice['delete'], $notice['return']);
                    } else {
                        $this->afterProposalSave = $notice['destination'];
                        $this->save();
                    }
                } finally {
                    $this->confirmedEdit = null;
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
        return 'Mudanças na proposta emitida exigem revisão. Salvar mantém o documento oficial e o aceite anterior intactos.';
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
        $data = ['customer_id' => $case->customer_id] + CaseImpact::commercial($base, $case->commercial_changes['data'] ?? null);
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
            app(EditCase::class)->commercial(auth()->user(), $this->serviceCase()->id, $this->version, $this->baseId, PlannedMode::changeDefault($this->proposalInput($data), $this->proposalBaseline['default_mode'] ?? null), $this->confirmedEdit, $this->deletingItem);

            return $record;
        } catch (RevisionConfirmation $notice) {
            if ($this->confirmedEdit) {
                throw ValidationException::withMessages(['data.items' => 'Os dados mudaram. Confira as alterações e salve novamente.']);
            }
            $this->revisionNotice = [
                'key' => $this->savingItemKey, 'delete' => $this->deletingItem,
                'signature' => $notice->signature, 'order' => $notice->order, 'proposal' => $notice->proposal,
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
