<?php

namespace App\Filament\Resources\ProposalResource\Pages;

use App\Actions\Proposals\CreateProposalRevision;
use App\Actions\Proposals\IssueProposalRevision;
use App\Actions\Proposals\LinkProposalDraft;
use App\Actions\Proposals\RecordProposalDecision;
use App\Actions\Proposals\StartReceiptRequest;
use App\Enums\CustomerRequestStatus;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ProposalResource\DraftEditor;
use App\Filament\Support\FormErrors;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\ProposalRevision;
use App\Models\WorkOrder;
use App\Services\Proposals\ProposalSnapshot;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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
    }

    public function getTitle(): string
    {
        return $this->record->number?->display_number ?? 'Proposta em rascunho';
    }

    private function selectedRevision(): ProposalRevision
    {
        return $this->record->revisions()->with(['pdfFile', 'decision.actor.user', 'decision.evidence'])->findOrFail($this->viewRevisionId);
    }

    protected function getViewData(): array
    {
        $selected = $this->selectedRevision();
        $snapshot = $selected->status === 'draft'
            ? app(ProposalSnapshot::class)->capture($selected, $this->record->number, includeLogo: false)
            : $selected->snapshot;

        return [
            'proposal' => $this->record, 'revision' => $selected, 'snapshot' => $snapshot, 'linkedOrder' => $this->record->workOrder()->with('number')->first(),
            'revisions' => $this->record->revisions()->with(['creator.user', 'formalizer.user', 'pdfFile', 'decision.actor.user'])->orderByDesc('revision_no')->get(),
        ];
    }

    protected function getHeaderActions(): array
    {
        $request = Gate::allows('viewAny', CustomerRequest::class)
            ? $this->record->requestLinks()->first(['customer_requests.id', 'customer_requests.status'])
            : null;

        return [
            Action::make('openRequest')->color('gray')->visible((bool) $request)
                ->label($request?->status === CustomerRequestStatus::Converted
                    ? 'Solicitação de origem #'.$request->id
                    : 'Abrir solicitação #'.$request?->id)
                ->url(fn () => $request ? CustomerRequestResource::getUrl('view', ['record' => $request]) : null),
            Action::make('startReceipt')->label('Iniciar solicitação de recebimento')->color('gray')->icon('heroicon-o-inbox-arrow-down')
                ->authorize(fn () => Gate::allows('startReceipt', $this->record))
                ->visible(fn () => ! $request && Proposal::query()->whereKey($this->record->id)->pendingFirstAcceptance()->exists())
                ->requiresConfirmation()->modalHeading('Iniciar solicitação de recebimento?')
                ->modalDescription('Uma solicitação será vinculada a esta proposta para registrar os equipamentos entregues. A revisão comercial permanece intacta.')
                ->modalSubmitActionLabel('Criar solicitação')
                ->action(function (Action $action) {
                    try {
                        $request = app(StartReceiptRequest::class)->execute(Filament::auth()->user(), $this->record);
                    } catch (ValidationException $failure) {
                        Notification::make()->danger()->persistent()->title('Recebimento indisponível')->body($failure->getMessage())->send();
                        $action->halt();
                    } catch (AuthorizationException|ModelNotFoundException $failure) {
                        throw $failure;
                    } catch (Throwable $failure) {
                        report($failure);
                        Notification::make()->danger()->persistent()->title('Falha ao iniciar a solicitação')
                            ->body('Atualize a proposta e tente novamente.')->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title('Solicitação vinculada')->send();
                    $this->redirect(CustomerRequestResource::getUrl('view', ['record' => $request]));
                }),
            Action::make('preview')->label(fn () => $this->selectedRevision()->status === 'draft' ? 'Prévia PDF' : 'Visualizar PDF')
                ->visible(fn () => ! $this->selectedRevision()->reviewWarning())
                ->icon('heroicon-o-document-text')->color('gray')->url(fn () => route('proposals.document', [
                    'tenant' => Filament::getTenant()->slug, 'proposal' => $this->record->id, 'revision' => $this->viewRevisionId,
                ]))->openUrlInNewTab(),
            Action::make('download')->label('Baixar PDF')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => $this->selectedRevision()->pdf_file_id !== null)
                ->url(fn () => route('private-files.download', ['tenant' => Filament::getTenant()->slug, 'identifier' => $this->selectedRevision()->pdfFile?->identifier ?? ''])),
            DraftEditor::action()->color('gray'),
            $this->linkDraftAction(),
            $this->issueAction(),
            $this->sendProposalAction(),
            $this->decisionAction(),
            $this->newRevisionAction(),
        ];
    }

    public function linkDraftAction(): Action
    {
        return Action::make('linkDraft')->label('Vincular OS em rascunho')->icon('heroicon-o-link')->color('gray')
            ->visible(fn () => Gate::allows('linkDraft', $this->record) && ! $this->record->workOrder()->exists())
            ->authorize(fn () => Gate::allows('linkDraft', $this->record))
            ->modalHeading('Vincular rascunho do atendimento')
            ->modalDescription('Ao aceitar a proposta, a OS selecionada receberá o planejamento aprovado. Os recebimentos já registrados permanecerão vinculados.')
            ->modalSubmitActionLabel('Vincular')
            ->schema([
                Select::make('work_order_id')->label('OS em rascunho')->required()->searchable()
                    ->options(fn () => WorkOrder::query()->where('customer_id', $this->record->customer_id)->where('operational_status', 'draft')->whereNull('source_proposal_id')->latest('id')->get()->mapWithKeys(fn ($order) => [$order->id => 'Rascunho #'.$order->id.' · '.$order->direct_reason])->all()),
            ])->action(function (array $data) {
                try {
                    app(LinkProposalDraft::class)->execute(Filament::auth()->user(), $this->record, (int) $data['work_order_id']);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                Notification::make()->success()->title('OS vinculada')->send();
            });
    }

    public function decisionAction(): Action
    {
        return Action::make('decision')->label('Registrar resposta do cliente')->icon('heroicon-o-check-circle')
            ->visible(fn () => $this->selectedRevision()->status === 'awaiting_approval' && $this->record->current_revision_id === $this->viewRevisionId && Gate::allows('recordDecision', $this->record))
            ->authorize(fn () => Gate::allows('recordDecision', $this->record))
            ->slideOver()->modalHeading(fn () => 'Resposta do cliente · Revisão '.$this->selectedRevision()->displayNumber())
            ->modalDescription('Registre o aceite ou a recusa que o cliente comunicou. Um aceite válido gera ou atualiza o vínculo da OS.')
            ->modalSubmitActionLabel('Registrar resposta do cliente')->unsavedChangesAlert()
            ->schema([
                Select::make('decision')->label('Decisão do cliente')->options(fn () => ($this->selectedRevision()->displayStatus() === 'expired' ? [] : ['approved' => 'Aceite / aprovação']) + ['rejected' => 'Recusa'])->required(),
                TextInput::make('authorized_by_name')->label('Nome de quem respondeu pelo cliente')->required()->maxLength(255),
                DateTimePicker::make('decided_at')->label('Data e hora da resposta ('.app(TenantContext::class)->tenant()->timezone.')')->format('Y-m-d H:i:s')->required()->default(fn () => now(app(TenantContext::class)->tenant()->timezone)->format('Y-m-d H:i:s')),
                Select::make('method')->label('Como o cliente respondeu?')->options(RecordProposalDecision::METHODS)->required(),
                TextInput::make('reference')->label('Referência da resposta')->maxLength(255)->helperText('Informe a referência da resposta ou anexe o comprovante.'),
                FileUpload::make('evidence')->label('Comprovante (opcional)')->storeFiles(false)->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg'])->maxSize(10240),
                Textarea::make('notes')->label('Observações')->rows(2)->maxLength(10000),
            ])->action(function (Action $action, array $data) {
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
        return Action::make('issue')->label('Emitir proposta')->icon('heroicon-o-check-circle')
            ->visible(function () {
                $revision = $this->selectedRevision();

                return $revision->status === 'draft' && ! $revision->reviewWarning() && Gate::allows('issue', $this->record);
            })
            ->authorize(fn () => Gate::allows('issue', $this->record))
            ->requiresConfirmation()->modalHeading('Emitir esta revisão da proposta?')
            ->modalDescription('O PDF será gerado com os dados conferidos e a proposta ficará aguardando aprovação. Alterações futuras exigirão uma nova revisão.')
            ->modalSubmitActionLabel('Emitir proposta')
            ->action(function (Action $action) {
                try {
                    $revision = app(IssueProposalRevision::class)->execute(Filament::auth()->user(), $this->record, $this->viewRevisionId, $this->fingerprint);
                } catch (ValidationException $failure) {
                    Notification::make()->danger()->persistent()->title('Não foi possível emitir a proposta')->body(implode(' ', Arr::flatten($failure->errors())))->send();
                    $action->halt();
                } catch (AuthorizationException|ModelNotFoundException $failure) {
                    throw $failure;
                } catch (Throwable $failure) {
                    report($failure);
                    Notification::make()->danger()->persistent()->title('Falha na geração do PDF')->body('Confira a proposta e tente novamente. A revisão permanece disponível para nova tentativa.')->send();
                    $action->halt();
                }
                Notification::make()->success()->title('Proposta emitida')->send();
                $this->redirect(ProposalResource::getUrl('view', ['record' => $revision->proposal_id, 'revision' => $revision->id]));
            });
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
                $this->redirect(ProposalResource::getUrl('edit', ['record' => $this->record]));
            });
    }
}
