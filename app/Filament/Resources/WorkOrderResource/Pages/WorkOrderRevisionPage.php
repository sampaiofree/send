<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Actions\WorkOrders\ManageWorkOrderRevisions;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Actions\WorkOrders\ReleaseWorkOrderRevision;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Resources\WorkOrderResource\DraftForm;
use App\Filament\Support\EditsItemDetails;
use App\Filament\Support\FormErrors;
use App\Models\WorkOrderRevision;
use App\Services\Executions\WorkOrderRevisionDiff;
use App\Services\Tenancy\TenantContext;
use App\Services\WorkOrders\ProposalOperationalPlan;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class WorkOrderRevisionPage extends Page
{
    use EditsItemDetails;
    use HasUnsavedDataChangesAlert;
    use InteractsWithRecord;

    protected static string $resource = WorkOrderResource::class;

    protected string $view = 'filament.work-orders.revision';

    #[Locked]
    public int $revisionId;

    #[Locked]
    public string $fingerprint = '';

    #[Url]
    public string $tab = 'planning';

    #[Url]
    public ?int $compare = null;

    public ?array $data = [];

    public function mount(int|string $record, int $revision): void
    {
        $this->record = $this->resolveRecord($record);
        $this->revisionId = $revision;
        $this->authorizeRevision();
        $current = $this->revision();
        $this->fingerprint = $current->fingerprint();
        if ($this->editable()) {
            $ids = $current->discrepancyLinks()->pluck('discrepancy_id')->all();
            $data = DraftForm::display($current->planningData(), $current) + ['change_reason' => $current->change_reason, 'difference_ids' => $ids];
            $this->form->fill($data);
            $this->rememberData();
            $difference = request()->integer('difference');
            if ($difference && Gate::allows('reconcile', $this->record) && array_key_exists($difference, $this->differenceOptions())) {
                $this->data['difference_ids'] = array_values(array_unique([...$ids, $difference]));
            }
        } else {
            $this->rememberData();
        }
    }

    public function hydrate(): void
    {
        $this->authorizeRevision();
    }

    protected function authorizeAccess(): void
    {
        $this->authorizeRevision();
        abort_unless($this->editable(), 403);
    }

    private function authorizeRevision(): void
    {
        Gate::authorize('view', $this->record);
        $this->revision();
    }

    protected function revision(): WorkOrderRevision
    {
        return $this->record->revisions()->findOrFail($this->revisionId);
    }

    public function editable(): bool
    {
        return $this->revision()->revision_no > 0 && $this->revision()->status === 'draft' && Gate::allows('revise', $this->record);
    }

    public function getTitle(): string
    {
        return 'Revisão '.$this->revision()->displayNumber().' · '.$this->record->number->display_number;
    }

    public function form(Schema $schema): Schema
    {
        return WorkOrderResource::planningForm($schema->model($this->record), true, [
            Section::make('Motivo e conciliação')->schema([
                Textarea::make('change_reason')->label('Justificativa da revisão')->required()->maxLength(10000)->rows(2),
                Select::make('difference_ids')->label('Divergências relacionadas')->multiple()->searchable()->options(fn () => $this->differenceOptions())
                    ->disabled(fn () => Gate::denies('reconcile', $this->record))->dehydrated()->helperText('Inclua as divergências encaminhadas para revisão quando aplicável.'),
            ]),
        ])->statePath('data')->disabled(fn () => ! $this->editable());
    }

    private function differenceOptions(): array
    {
        $linked = $this->revision()->discrepancyLinks()->pluck('discrepancy_id');

        return $this->record->executionDiscrepancies()->where(fn ($query) => $query->whereIn('id', $linked)->orWhere(fn ($q) => $q->where('status', 'in_review')->whereHas('latestEvent', fn ($event) => $event->where('requires_revision', true))))
            ->with('executionItem')->get()->mapWithKeys(fn ($difference) => [$difference->id => $difference->label().' · '.($difference->executionItem?->asset_snapshot['tag'] ?? $difference->executionItem?->asset_snapshot['internal_code'] ?? 'Ocorrência '.$difference->execution_item_id)])->all();
    }

    public function save(): void
    {
        $this->authorizeRevision();
        Gate::authorize('revise', $this->record);
        $data = $this->form->getState();
        try {
            $revision = DraftForm::saveRevision($data, $this->record, $this->revision(), $this->fingerprint);
        } catch (ValidationException $failure) {
            if (isset($failure->errors()['revision'])) {
                Notification::make()->danger()->persistent()->title('Revisão desatualizada')->body($failure->getMessage())->send();

                return;
            }
            throw FormErrors::forSchema($failure, $this->form);
        }
        $this->fingerprint = $revision->fingerprint();
        $this->form->fill(DraftForm::display($revision->planningData(), $revision) + ['change_reason' => $revision->change_reason, 'difference_ids' => $revision->discrepancyLinks()->pluck('discrepancy_id')->all()]);
        $this->rememberData();
        Notification::make()->success()->title('Rascunho da revisão salvo')->send();
        $this->tab = 'comparison';
    }

    protected function getViewData(): array
    {
        $revision = $this->revision()->load(['baseRevision', 'creator.user', 'releaser.user', 'abandoner.user', 'authorizations', 'discrepancyLinks.discrepancy.latestEvent.authorization', 'discrepancyLinks.discrepancy.executionItem']);
        $base = $this->compare ? $this->record->revisions()->findOrFail($this->compare) : $revision->baseRevision;
        $snapshot = $revision->snapshot ?? $revision->preview_snapshot;
        $reference = $base?->snapshot ?? $base?->preview_snapshot;
        if ($this->record->source_proposal_id) {
            $snapshot['responsibilities'] = ProposalOperationalPlan::appliedResponsibilities($revision);
            if ($base) {
                $reference['responsibilities'] = ProposalOperationalPlan::appliedResponsibilities($base);
            }
        }
        $comparison = app(WorkOrderRevisionDiff::class)->compare($reference, $snapshot ?? []);

        return ['revision' => $revision, 'base' => $base, 'snapshot' => $snapshot, 'comparison' => $comparison,
            'revisions' => $this->record->revisions()->whereKeyNot($revision->id)->whereNotNull('snapshot')->orderByDesc('revision_no')->get(), 'editable' => $this->editable(), 'timezone' => app(TenantContext::class)->tenant()->timezone,
            'blockingCount' => $this->record->executionDiscrepancies()->whereIn('blocking_status', ['unassessed', 'blocking'])->count()];
    }

    protected function getHeaderActions(): array
    {
        $back = ServiceCaseResource::forSource($this->record, 'documentos');

        return [
            Action::make('case')->label('Voltar ao atendimento')->color('gray')->url($back)->visible((bool) $back),
            Action::make('releaseRevision')->label('Liberar revisão')->icon('heroicon-o-check-circle')
                ->visible(fn () => $this->revision()->status === 'draft' && $this->tab === 'comparison' && ($this->compare === null || $this->compare === $this->record->current_released_revision_id) && Gate::allows('releaseRevision', $this->record))
                ->authorize(fn () => Gate::allows('releaseRevision', $this->record))->requiresConfirmation()->modalHeading('Liberar esta revisão?')
                ->modalDescription('Confira o comparativo e as autorizações. Esta revisão se tornará vigente e o histórico das anteriores será preservado.')
                ->modalSubmitActionLabel('Confirmar liberação')->closeModalByClickingAway(false)->unsavedChangesAlert()
                ->schema(fn () => $this->record->latestCommercialAcceptance()->first()?->latestApplication?->work_order_revision_id === $this->revisionId ? [] : [
                    TextInput::make('authorized_by_name')->label('Quem autorizou')->required()->maxLength(255),
                    Select::make('method')->label('Meio da autorização')->options(ReleaseWorkOrder::METHODS)->required(),
                    DateTimePicker::make('occurred_at')->label('Data e hora da autorização ('.app(TenantContext::class)->tenant()->timezone.')')->seconds(false)->format('Y-m-d H:i:s')->required(),
                    TextInput::make('reference')->label('Referência da autorização')->required()->maxLength(255),
                ])->action(function (Action $action, array $data) {
                    if ($this->compare !== null && $this->compare !== $this->record->current_released_revision_id) {
                        Notification::make()->warning()->persistent()->title('Compare o rascunho com a revisão vigente antes de liberar.')->send();
                        $action->halt();
                    }
                    if ($this->editable() && $this->savedDataHash !== md5((string) str(json_encode($this->data, JSON_UNESCAPED_UNICODE))->replace('\\', ''))) {
                        Notification::make()->warning()->persistent()->title('Salve as alterações do planejamento antes de liberar.')->send();
                        $action->halt();
                    }
                    try {
                        $revision = app(ReleaseWorkOrderRevision::class)->execute(Filament::auth()->user(), $this->record, $this->revisionId, $this->fingerprint, $data);
                    } catch (ValidationException $failure) {
                        if (array_diff(array_keys($failure->errors()), ['authorized_by_name', 'method', 'occurred_at', 'reference'])) {
                            Notification::make()->danger()->persistent()->title('Não foi possível liberar a revisão')->body($failure->getMessage())->send();
                            $action->halt();
                        }
                        throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                    }
                    $this->rememberData();
                    Notification::make()->success()->title('Revisão '.$revision->displayNumber().' liberada')->send();
                    $this->redirect(WorkOrderResource::getUrl('view', ['record' => $this->record, 'tab' => 'planning']));
                }),
            Action::make('abandonRevision')->label('Abandonar revisão')->color('danger')->visible(fn () => $this->editable())
                ->authorize(fn () => Gate::allows('revise', $this->record))->requiresConfirmation()->modalHeading('Abandonar esta revisão?')
                ->modalDescription('A revisão em elaboração será encerrada, inclusive as alterações ainda não salvas. A revisão vigente e as pendências continuarão registradas.')
                ->modalSubmitActionLabel('Abandonar revisão')->schema([Textarea::make('reason')->label('Motivo do abandono')->required()->maxLength(10000)])
                ->action(function (Action $action, array $data) {
                    try {
                        app(ManageWorkOrderRevisions::class)->abandon(Filament::auth()->user(), $this->record, $this->revisionId, $this->fingerprint, $data['reason']);
                    } catch (ValidationException $failure) {
                        Notification::make()->danger()->persistent()->title('Não foi possível abandonar')->body($failure->getMessage())->send();
                        $action->halt();
                    }
                    $this->rememberData();
                    Notification::make()->success()->title('Revisão abandonada')->send();
                    $this->redirect(WorkOrderResource::getUrl('view', ['record' => $this->record, 'tab' => 'revisions']));
                }),
        ];
    }
}
