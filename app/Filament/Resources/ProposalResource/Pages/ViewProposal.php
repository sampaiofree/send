<?php

namespace App\Filament\Resources\ProposalResource\Pages;

use App\Actions\Proposals\CreateProposalRevision;
use App\Actions\Proposals\RecordProposalDecision;
use App\Enums\CustomerRequestStatus;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ProposalResource\DraftEditor;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Support\CancelProposalAction;
use App\Filament\Support\CaseNavigation;
use App\Filament\Support\FormErrors;
use App\Filament\Support\IssueProposalAction;
use App\Filament\Support\ProposalDecisionFields;
use App\Models\CustomerRequest;
use App\Models\ProposalRevision;
use App\Models\ServiceCase;
use App\Services\Proposals\ProposalSnapshot;
use App\Services\ServiceCases\CaseAccess;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Throwable;

class ViewProposal extends ViewRecord
{
    use SharesProposals;

    protected static string $resource = ProposalResource::class;

    protected string $view = 'filament.proposals.view';

    #[Url(as: 'revision')]
    public ?int $revisionQuery = null;

    #[Locked]
    public int $viewRevisionId;

    #[Locked]
    public string $fingerprint;

    #[Locked]
    public ?string $contentHash = null;

    protected function fillForm(): void
    {
        $selected = $this->revisionQuery ? $this->record->revisions()->findOrFail($this->revisionQuery)
            : ($this->record->draftRevision ?? $this->record->currentRevision);
        $this->viewRevisionId = $selected->id;
        $this->fingerprint = $selected->fingerprint();
        $this->contentHash = $selected->content_hash;

        if ($selected->status === 'draft' && ($case = $this->linkedCase())) {
            $this->redirect(ServiceCaseResource::proposalUrl($case, 'visualizar'));
        }
    }

    private function linkedCase(): ?ServiceCase
    {
        return once(fn () => ServiceCaseResource::sourceQuery($this->record)?->first());
    }

    protected function getLayoutData(): array
    {
        if ($case = $this->linkedCase()) {
            $areas = CaseNavigation::areas(...(new CaseAccess(auth()->user()))->records($case));
            CaseNavigation::register($case, $areas, 'documentos');
        }

        return parent::getLayoutData();
    }

    public function getBreadcrumbs(): array
    {
        if (! $case = $this->linkedCase()) {
            return parent::getBreadcrumbs();
        }

        return [
            ServiceCaseResource::getUrl('index', session(ServiceCaseResource::listKey(), [])) => 'Atendimentos',
            ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'documentos']) => '#'.$case->display_number,
            'Revisão da proposta',
        ];
    }

    public function getTitle(): string
    {
        return $this->record->number?->display_number ?? ($this->record->isCancelled() ? 'Proposta cancelada' : 'Proposta em rascunho');
    }

    private function selectedRevision(): ProposalRevision
    {
        return $this->record->revisions()->with(['pdfFile', 'decision.actor.user', 'decision.evidence'])->findOrFail($this->viewRevisionId);
    }

    protected function getViewData(): array
    {
        $selected = $this->selectedRevision();
        $snapshot = match (true) {
            $selected->hasIncompleteItems() => null,
            $selected->status === 'draft' => app(ProposalSnapshot::class)->capture($selected, $this->record->number, includeLogo: false),
            default => $selected->snapshot,
        };

        if ($case = $this->linkedCase()) {
            [, , $linkedOrder] = (new CaseAccess(auth()->user()))->records($case);
        } else {
            $linkedOrder = $this->record->workOrder()->with('number')->first();
        }

        return [
            'proposal' => $this->record, 'revision' => $selected, 'snapshot' => $snapshot, 'linkedOrder' => $linkedOrder,
            'revisions' => $this->record->revisions()->with(['creator.user', 'formalizer.user', 'pdfFile', 'decision.actor.user'])->orderByDesc('revision_no')->get(),
        ];
    }

    protected function getHeaderActions(): array
    {
        $case = $this->linkedCase();
        $caseId = $case?->id;
        $back = $caseId ? ServiceCaseResource::getUrl('view', ['record' => $caseId, 'aba' => 'documentos']) : null;
        $request = Gate::allows('viewAny', CustomerRequest::class)
            ? $this->record->requestLinks()->first(['customer_requests.id', 'customer_requests.status'])
            : null;

        return [
            Action::make('case')->label('Voltar ao atendimento')->color('gray')->url($back)->visible((bool) $back),
            Action::make('openRequest')->color('gray')->visible((bool) $request)
                ->label(match (true) {
                    $case && $request && $case->customer_request_id === $request->id => 'Consultar solicitação',
                    $request?->status === CustomerRequestStatus::Converted => 'Solicitação de origem #'.$request->id,
                    default => 'Abrir solicitação #'.$request?->id,
                })
                ->url(fn () => match (true) {
                    ! $request => null,
                    $case?->customer_request_id === $request->id => ServiceCaseResource::requestUrl($case),
                    default => CustomerRequestResource::getUrl('view', ['record' => $request]),
                }),
            Action::make('preview')->label(fn () => $this->selectedRevision()->status === 'draft' ? 'Prévia PDF' : 'Visualizar PDF')
                ->visible(fn () => ! $this->selectedRevision()->reviewWarning() && (! $this->record->isCancelled() || $this->selectedRevision()->pdf_file_id))
                ->icon('heroicon-o-document-text')->color('gray')->url(fn () => route('proposals.document', [
                    'tenant' => Filament::getTenant()->slug, 'proposal' => $this->record->id, 'revision' => $this->viewRevisionId,
                ]))->openUrlInNewTab(),
            Action::make('download')->label('Baixar PDF')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => $this->selectedRevision()->pdf_file_id !== null)
                ->url(fn () => route('private-files.download', ['tenant' => Filament::getTenant()->slug, 'identifier' => $this->selectedRevision()->pdfFile?->identifier ?? ''])),
            DraftEditor::action()->color('gray'),
            $this->issueAction(),
            $caseId ? Action::make('caseDelivery')->label('Enviar ao cliente')->icon('heroicon-o-paper-airplane')
                ->visible(fn () => $this->canSend())
                ->url(ServiceCaseResource::getUrl('view', ['record' => $caseId, 'aba' => 'proposta', 'subaba' => 'enviar']))
                : $this->sendProposalAction(),
            $caseId ? Action::make('caseDecision')->label('Registrar resposta do cliente')->icon('heroicon-o-check-circle')
                ->visible(fn () => $this->record->current_revision_id === $this->viewRevisionId && $this->selectedRevision()->status === 'awaiting_approval')
                ->authorize(fn () => Gate::allows('recordDecision', $this->record))
                ->url(ServiceCaseResource::getUrl('view', ['record' => $caseId, 'aba' => 'proposta', 'subaba' => 'resposta']))
                : $this->decisionAction(),
            $this->newRevisionAction(),
            ActionGroup::make([
                CancelProposalAction::make($this->record, ProposalResource::getUrl('view', ['record' => $this->record])),
            ])->label('Mais opções da proposta')->visible(fn () => ! $case && $this->viewRevisionId === ($this->record->draftRevision?->id ?? $this->record->current_revision_id)),
        ];
    }

    public function decisionAction(): Action
    {
        return Action::make('decision')->label('Registrar resposta do cliente')->icon('heroicon-o-check-circle')
            ->visible(fn () => $this->selectedRevision()->status === 'awaiting_approval' && $this->record->current_revision_id === $this->viewRevisionId && Gate::allows('recordDecision', $this->record))
            ->authorize(fn () => Gate::allows('recordDecision', $this->record))
            ->slideOver()->modalHeading(fn () => 'Resposta do cliente · Revisão '.$this->selectedRevision()->displayNumber())
            ->modalDescription(function () {
                $issued = $this->selectedRevision();
                if ($issued->displayStatus() === 'expired') {
                    return 'A validade terminou. Esta revisão só pode receber uma recusa.';
                }

                return ProposalDecisionFields::draftNotice($this->record, $issued)
                    ?? 'Registre o aceite ou a recusa que o cliente comunicou. Um aceite válido gera ou atualiza o vínculo da OS.';
            })
            ->modalSubmitActionLabel('Registrar resposta do cliente')->unsavedChangesAlert()
            ->schema(fn () => ProposalDecisionFields::make($this->selectedRevision()->displayStatus() === 'expired' || $this->record->draftBlocksApproval()))
            ->action(function (Action $action, array $data) {
                try {
                    $decision = app(RecordProposalDecision::class)->execute(Filament::auth()->user(), $this->record, $this->viewRevisionId, $this->contentHash ?? '', Arr::except($data, ['evidence']), $data['evidence'] ?? null);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                } catch (AuthorizationException|ModelNotFoundException $failure) {
                    throw $failure;
                } catch (Throwable $failure) {
                    report($failure);
                    Notification::make()->danger()->persistent()->title('Não foi possível registrar a resposta')->body('Confira o comprovante e tente novamente.')->send();
                    $action->halt();
                }
                Notification::make()->success()->title($decision->decision === 'approved' ? 'Aceite registrado' : 'Recusa registrada')->send();
                $this->redirect(ProposalResource::getUrl('view', ['record' => $this->record, 'revision' => $this->viewRevisionId]));
            });
    }

    public function issueAction(): Action
    {
        return IssueProposalAction::make($this->record, $this->selectedRevision(), $this->fingerprint);
    }

    public function newRevisionAction(): Action
    {
        return Action::make('newRevision')->label('Nova revisão')->icon('heroicon-o-document-plus')
            ->visible(fn () => $this->record->current_revision_id === $this->viewRevisionId && ! $this->record->draftRevision()->exists() && Gate::allows('revise', $this->record))
            ->authorize(fn () => Gate::allows('revise', $this->record))
            ->requiresConfirmation()->modalHeading('Criar nova revisão?')
            ->modalDescription('O planejamento comercial será copiado para um rascunho. A revisão emitida continuará disponível com o PDF original.')
            ->modalSubmitActionLabel('Criar revisão')
            ->schema([Textarea::make('reason')->label('Motivo da revisão')->required()->rows(3)->maxLength(10000)])
            ->action(function (array $data) {
                try {
                    $revision = app(CreateProposalRevision::class)->execute(Filament::auth()->user(), $this->record, $this->viewRevisionId, $data['reason']);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                $this->record->setRelation('draftRevision', $revision);
                if (DraftEditor::prepare($this->record, revisionCreated: true) === null) {
                    return;
                }
                Notification::make()->success()->title('Revisão '.$revision->displayNumber().' criada')->send();
                $this->redirect(DraftEditor::url($this->record));
            });
    }
}
