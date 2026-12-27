<?php

namespace App\Livewire\ServiceCases;

use App\Actions\Proposals\SendProposal;
use App\Filament\Resources\ProposalResource\Pages\SharesProposals;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Support\FormErrors;
use App\Models\Proposal;
use App\Models\ProposalRevision;
use App\Models\ServiceCase;
use App\Models\TenantSetting;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

class CaseProposalDelivery extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use SharesProposals;

    #[Locked]
    public int $caseId;

    #[Locked]
    public int $viewRevisionId;

    #[Locked]
    public ?string $unavailable = null;

    public array $data = [];

    protected function inlineDelivery(): bool
    {
        return true;
    }

    #[Computed]
    public function record(): Proposal
    {
        abort_unless(ServiceCase::navigation(), 403);
        $case = ServiceCaseResource::getEloquentQuery()->findOrFail($this->caseId);
        Gate::authorize('view', $case);
        abort_unless($case->proposal_id && $case->proposal?->current_revision_id === $this->viewRevisionId, 404);
        abort_unless(Gate::any(['share', 'deliveryHistory'], $case->proposal), 403);

        return $case->proposal;
    }

    private function selectedRevision(): ProposalRevision
    {
        return $this->record->currentRevision;
    }

    public function mount(int $caseId, int $revisionId): void
    {
        $this->caseId = $caseId;
        $this->viewRevisionId = $revisionId;
        $previous = request()->integer('reenviar') ?: null;
        if ($previous) {
            Gate::authorize('deliveryHistory', $this->record);
            abort_unless($this->canSend(), 403);
        }
        if ($this->canSend()) {
            try {
                $this->form->fill($this->startComposition($previous));
            } catch (AuthorizationException|ModelNotFoundException $error) {
                throw $error;
            } catch (Throwable $error) {
                $this->composition = [];
                $this->unavailable = $this->failureMessage($error);
            }
        }
        $this->rememberData();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components(fn () => $this->composition && $this->canSend() ? $this->deliveryFields() : []);
    }

    public function updatingData(): void
    {
        $this->reviewSignature = null;
    }

    private function deliveryData(): array
    {
        abort_unless($this->canSend() && ($this->composition['member'] ?? null) === app(TenantContext::class)->membership()->id, 403);

        return $this->form->getState();
    }

    public function review(SendProposal $send): void
    {
        $this->reviewSignature = null;
        if ($this->record->draftBlocksApproval()) {
            $this->addError('delivery', Proposal::DRAFT_DELIVERY_BLOCKER);

            return;
        }
        $data = $this->deliveryData();

        try {
            $preview = $send->preview($this->record->id, $this->viewRevisionId, $data, $this->composition['previous']);
        } catch (ValidationException $error) {
            if (array_intersect(['document', 'review'], array_keys($error->errors()))) {
                $this->addError('delivery', $error->getMessage());

                return;
            }
            throw FormErrors::forSchema($error, $this->form);
        } catch (AuthorizationException|ModelNotFoundException $error) {
            throw $error;
        } catch (Throwable $error) {
            $this->addError('delivery', $this->failureMessage($error));

            return;
        }
        $this->resetErrorBag('delivery');
        $this->reviewSignature = $preview['signature'];
        $this->reviewRows = $preview['rows'];
        $this->mountAction('confirmDelivery');
    }

    public function confirmDeliveryAction(): Action
    {
        return Action::make('confirmDelivery')->label('Enviar ao cliente')
            ->authorize(fn () => $this->canSend() && filled($this->reviewSignature))
            ->requiresConfirmation()->modalHeading('Confirmar envio da revisão '.$this->selectedRevision()->displayNumber().'?')
            ->modalDescription('Ao confirmar, as mensagens abaixo entrarão na fila de envio.')
            ->modalWidth(Width::TwoExtraLarge)->modalSubmitActionLabel('Enviar ao cliente')->modalCancelActionLabel('Voltar e editar')
            ->modalContent(fn () => view('filament.proposals.review', ['rows' => $this->reviewRows]))
            ->action(function (SendProposal $send) {
                $data = $this->deliveryData();
                try {
                    $send->confirm($this->record->id, $this->viewRevisionId, $data, $this->composition['operation'],
                        $this->reviewSignature, $this->composition['previous']);
                } catch (AuthorizationException|ModelNotFoundException $error) {
                    throw $error;
                } catch (Throwable $error) {
                    $this->reviewSignature = null;
                    Notification::make()->danger()->persistent()->title('Confira o envio')->body($this->failureMessage($error))->send();

                    return;
                }
                $this->reviewSignature = null;
                $this->rememberData();
                Notification::make()->success()->title('Solicitação de envio registrada')->send();
                $this->redirect($this->deliveryUrl());
            });
    }

    private function failureMessage(Throwable $error): string
    {
        if ($error instanceof ValidationException) {
            return $error->getMessage();
        }
        Log::warning('proposal.share_unavailable', ['proposal_id' => $this->record->id, 'type' => $error::class]);

        return 'Confira o histórico de envios antes de tentar novamente.';
    }

    protected function deliveryUrl(?int $previous = null): string
    {
        return ServiceCaseResource::getUrl('view', ['record' => $this->caseId, 'aba' => 'proposta', 'subaba' => 'enviar', 'reenviar' => $previous]);
    }

    public function render(): View
    {
        $canSend = $this->canSend() && $this->composition;
        $canRead = Gate::allows('deliveryHistory', $this->record);
        $previous = $this->composition['previous'] ?? null;

        return view('filament.service-cases.delivery', [
            'revision' => $this->selectedRevision(), 'canSend' => $canSend, 'canRead' => $canRead,
            'active' => Gate::allows('share', $this->record) ? $this->activeLink() : null,
            'prior' => $previous && $canSend ? app(SendProposal::class)->prior($this->record, $previous) : null,
            'editable' => $canSend && TenantSetting::query()->value('allow_message_customization'),
            'revisions' => $canRead ? $this->record->revisions()->whereNotNull('formalized_at')->orderByDesc('revision_no')->get(['id', 'revision_no']) : collect(),
        ]);
    }
}
