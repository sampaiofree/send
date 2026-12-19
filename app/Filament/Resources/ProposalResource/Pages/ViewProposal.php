<?php

namespace App\Filament\Resources\ProposalResource\Pages;

use App\Actions\Proposals\CreateProposalRevision;
use App\Actions\Proposals\IssueProposalRevision;
use App\Actions\Proposals\LinkProposalDraft;
use App\Actions\Proposals\RecordProposalDecision;
use App\Filament\Resources\ProposalResource;
use App\Filament\Support\FormErrors;
use App\Models\ProposalRevision;
use App\Models\WorkOrder;
use App\Services\Proposals\ProposalSnapshot;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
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
        return [
            Action::make('preview')->label(fn () => $this->selectedRevision()->status === 'draft' ? 'Prévia PDF' : 'Visualizar PDF')
                ->icon('heroicon-o-document-text')->color('gray')->url(fn () => route('proposals.document', [
                    'tenant' => Filament::getTenant()->slug, 'proposal' => $this->record->id, 'revision' => $this->viewRevisionId,
                ]))->openUrlInNewTab(),
            Action::make('download')->label('Baixar PDF')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => $this->selectedRevision()->pdf_file_id !== null)
                ->url(fn () => route('private-files.download', ['tenant' => Filament::getTenant()->slug, 'identifier' => $this->selectedRevision()->pdfFile?->identifier ?? ''])),
            EditAction::make()->label('Editar rascunho')->icon('heroicon-o-pencil-square')->color('gray')->visible(fn () => Gate::allows('update', $this->record)),
            $this->linkDraftAction(),
            $this->issueAction(),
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
        return Action::make('decision')->label('Registrar decisão')->icon('heroicon-o-check-circle')
            ->visible(fn () => $this->selectedRevision()->status === 'awaiting_approval' && $this->record->current_revision_id === $this->viewRevisionId && Gate::allows('recordDecision', $this->record))
            ->authorize(fn () => Gate::allows('recordDecision', $this->record))
            ->slideOver()->modalHeading(fn () => 'Decisão comercial · Revisão '.$this->selectedRevision()->displayNumber())
            ->modalDescription('Registre a decisão efetivamente comunicada pelo cliente. Um aceite válido gera ou atualiza o vínculo da OS.')
            ->modalSubmitActionLabel('Registrar decisão')->unsavedChangesAlert()
            ->schema([
                Select::make('decision')->label('Decisão do cliente')->options(fn () => ($this->selectedRevision()->displayStatus() === 'expired' ? [] : ['approved' => 'Aceite / aprovação']) + ['rejected' => 'Recusa'])->required(),
                TextInput::make('authorized_by_name')->label('Quem autorizou ou respondeu')->required()->maxLength(255),
                DateTimePicker::make('decided_at')->label('Data e hora reais ('.app(TenantContext::class)->tenant()->timezone.')')->format('Y-m-d H:i:s')->required()->default(fn () => now(app(TenantContext::class)->tenant()->timezone)->format('Y-m-d H:i:s')),
                Select::make('method')->label('Meio da decisão')->options(RecordProposalDecision::METHODS)->required(),
                TextInput::make('reference')->label('Referência')->maxLength(255)->helperText('Informe a referência ou anexe a evidência correspondente.'),
                FileUpload::make('evidence')->label('Evidência (opcional)')->storeFiles(false)->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg'])->maxSize(10240),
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
                    Notification::make()->danger()->persistent()->title('Não foi possível registrar a decisão')->body('Confira a evidência e tente novamente.')->send();
                    $action->halt();
                }
                Notification::make()->success()->title($decision->decision === 'approved' ? 'Aceite registrado' : 'Recusa registrada')->send();
                $this->redirect(ProposalResource::getUrl('view', ['record' => $this->record, 'revision' => $this->viewRevisionId]));
            });
    }

    public function issueAction(): Action
    {
        return Action::make('issue')->label('Formalizar proposta')->icon('heroicon-o-check-circle')
            ->visible(fn () => $this->selectedRevision()->status === 'draft' && Gate::allows('issue', $this->record))
            ->authorize(fn () => Gate::allows('issue', $this->record))
            ->requiresConfirmation()->modalHeading('Formalizar esta revisão?')
            ->modalDescription('O PDF será gerado com os dados conferidos e a proposta ficará aguardando aprovação. Alterações futuras exigirão uma nova revisão.')
            ->modalSubmitActionLabel('Gerar PDF e formalizar')
            ->action(function (Action $action) {
                try {
                    $revision = app(IssueProposalRevision::class)->execute(Filament::auth()->user(), $this->record, $this->viewRevisionId, $this->fingerprint);
                } catch (ValidationException $failure) {
                    Notification::make()->danger()->persistent()->title('Não foi possível formalizar')->body(implode(' ', Arr::flatten($failure->errors())))->send();
                    $action->halt();
                } catch (AuthorizationException|ModelNotFoundException $failure) {
                    throw $failure;
                } catch (Throwable $failure) {
                    report($failure);
                    Notification::make()->danger()->persistent()->title('Falha na geração do PDF')->body('Confira a proposta e tente novamente. A revisão permanece disponível para nova tentativa.')->send();
                    $action->halt();
                }
                Notification::make()->success()->title('Proposta formalizada')->send();
                $this->redirect(ProposalResource::getUrl('view', ['record' => $revision->proposal_id, 'revision' => $revision->id]));
            });
    }

    public function newRevisionAction(): Action
    {
        return Action::make('newRevision')->label('Nova revisão')->icon('heroicon-o-document-plus')
            ->visible(fn () => $this->record->current_revision_id === $this->viewRevisionId && ! $this->record->draftRevision()->exists() && Gate::allows('revise', $this->record))
            ->authorize(fn () => Gate::allows('revise', $this->record))
            ->requiresConfirmation()->modalHeading('Criar nova revisão?')
            ->modalDescription('O planejamento comercial será copiado para um rascunho. A revisão formalizada continuará disponível com o PDF original.')
            ->modalSubmitActionLabel('Criar revisão')
            ->schema([Textarea::make('reason')->label('Motivo da revisão')->required()->rows(3)->maxLength(10000)])
            ->action(function (array $data) {
                try {
                    $revision = app(CreateProposalRevision::class)->execute(Filament::auth()->user(), $this->record, $this->viewRevisionId, $data['reason']);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                Notification::make()->success()->title('Revisão '.$revision->displayNumber().' criada')->send();
                $this->redirect(ProposalResource::getUrl('edit', ['record' => $this->record]));
            });
    }
}
