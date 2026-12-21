<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Actions\Discrepancies\ReconcileDiscrepancy;
use App\Actions\WorkOrders\ApplyCommercialAcceptance;
use App\Actions\WorkOrders\CompleteWorkOrder;
use App\Actions\WorkOrders\ManageWorkOrderRevisions;
use App\Actions\WorkOrders\RecordFinalDisposition;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Enums\DiscrepancyDecision;
use App\Enums\PermissionKey;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\AssetCustodyEventResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\FormErrors;
use App\Models\ActivityLog;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Certificate;
use App\Models\CustomerContact;
use App\Models\CustomerLocation;
use App\Models\ExecutionDiscrepancy;
use App\Models\Service;
use App\Models\WorkOrderRevisionItem;
use App\Services\Executions\PlannedItemProgress;
use App\Services\Locations\ExecutionLocation;
use App\Services\Tenancy\TenantContext;
use App\Services\WorkOrders\CommercialReleaseGuard;
use App\Services\WorkOrders\ProposalOperationalPlan;
use App\Services\WorkOrders\WorkOrderClosureReadiness;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

class ViewWorkOrder extends ViewRecord
{
    use WithPagination;

    #[Url]
    public string $tab = 'summary';

    protected static string $resource = WorkOrderResource::class;

    protected string $view = 'filament.work-orders.view';

    #[Locked]
    public string $fingerprint = '';

    protected function fillForm(): void
    {
        if ($this->record->operational_status === WorkOrderStatus::Draft) {
            $this->fingerprint = $this->record->fingerprint();
        }
    }

    public function getTitle(): string
    {
        return $this->record->releasedRevision?->snapshot['number'] ?? 'Conferir rascunho';
    }

    protected function getViewData(): array
    {
        $order = $this->record;
        $revision = $order->releasedRevision ?? $order->initialRevision;
        $proposal = $order->source_proposal_id ? $order->sourceProposal : null;
        $terms = $proposal ? ProposalOperationalPlan::appliedTerms($revision) : [];
        $commercial = [
            'applied' => $terms,
            'proposalNumber' => $proposal?->number?->display_number,
            'proposalUrl' => $proposal && Gate::allows('view', $proposal)
                ? ProposalResource::getUrl('view', ['record' => $proposal, 'revision' => $terms['revision_id'] ?? null]) : null,
            'commercialBlocker' => $revision->snapshot ? null : app(CommercialReleaseGuard::class)->initialBlocker($order),
        ];
        if ($revision->snapshot) {
            $canAudit = Gate::allows(PermissionKey::AuditView->value);
            $tab = in_array($this->tab, ['summary', 'planning', 'executions', 'comparison', 'revisions', 'closure', ...($canAudit ? ['history'] : [])], true) ? $this->tab : 'summary';
            $canCertificates = $tab === 'executions' && Gate::allows('viewAny', Certificate::class);
            $history = $tab === 'history' ? ActivityLog::query()->select('activity_logs.*', 'users.name as actor_name')->leftJoin('users', 'users.id', '=', 'activity_logs.actor_user_id')->where('activity_logs.tenant_id', $order->tenant_id)->where('activity_logs.customer_id', $order->customer_id)
                ->where(fn ($q) => $q->where(fn ($q) => $q->where('subject_type', 'work_order')->where('subject_id', $order->id))
                    ->orWhere(fn ($q) => $q->where('subject_type', 'work_order_revision')->whereIn('subject_id', $order->revisions()->select('id')))
                    ->orWhere(fn ($q) => $q->where('subject_type', 'service_execution_item')->whereIn('subject_id', $order->executionItems()->select('id')))
                    ->orWhere(fn ($q) => $q->where('subject_type', 'execution_discrepancy')->whereIn('subject_id', $order->executionDiscrepancies()->select('id')))
                    ->orWhere(fn ($q) => $q->where('subject_type', 'asset_custody_event')->whereIn('subject_id', $order->custodyEvents()->select('id'))))
                ->latest('activity_logs.id')->paginate(10, pageName: 'historyPage') : null;
            $planned = collect($revision->snapshot['items'])->groupBy(fn ($line) => $line['service']['id'].'|'.($line['type']['name'] ?? $line['service']['billing_unit']))
                ->map(fn ($lines) => ['service' => $lines->first()['service']['name'], 'unit' => $lines->first()['type']['name'] ?? $lines->first()['service']['billing_unit'],
                    'quantity' => $lines->reduce(fn ($total, $line) => bcadd($total, $line['quantity'], 3), '0')]);
            $plannedLines = in_array($tab, ['executions', 'comparison'], true)
                ? $revision->items()->with(['executionItems:id,tenant_id,customer_id,work_order_id,planned_item_id,service_id,asset_id,asset_snapshot,repeated_from_item_id,status,quantity', 'carriedExecutions'])
                    ->orderBy('line_no')->paginate(10, pageName: $tab === 'comparison' ? 'comparisonPage' : 'plannedPage') : null;
            $progress = app(PlannedItemProgress::class);
            $lineProgress = $plannedLines?->getCollection()->mapWithKeys(fn ($line) => [$line->id => $progress->calculate($line, $line->coveredExecutions())]);
            $discrepancies = $tab === 'comparison' ? $order->executionDiscrepancies()->with(['plannedItem', 'executionItem.execution.workOrder', 'detectedBy.user', 'latestEvent.actor.user', 'revisionLinks.revision'])->withCount('affectedItems')->latest('id')->paginate(10, pageName: 'differencesPage') : null;
            $revisions = $tab === 'revisions' ? $order->revisions()->with(['baseRevision', 'creator.user', 'releaser.user', 'abandoner.user', 'authorizations', 'discrepancyLinks.discrepancy'])->latest('revision_no')->paginate(10, pageName: 'revisionsPage') : null;

            return $commercial + ['plan' => $revision->snapshot, 'draft' => false, 'tab' => $tab, 'canAudit' => $canAudit, 'canCertificates' => $canCertificates, 'planned' => $planned, 'timezone' => app(TenantContext::class)->tenant()->timezone,
                'executionItems' => $tab === 'executions' ? $order->executionItems()->with(['responsible.user', 'execution', 'discrepancies'])
                    ->when($canCertificates, fn ($query) => $query->with(['certificates.workingRevision', 'certificates.number']))
                    ->latest('id')->paginate(10, pageName: 'itemsPage') : null,
                'itemCounts' => $order->executionItems()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
                'plannedLines' => $plannedLines, 'lineProgress' => $lineProgress, 'discrepancies' => $discrepancies,
                'history' => $history, 'revisions' => $revisions, 'closure' => $tab === 'closure' ? app(WorkOrderClosureReadiness::class)->inspect($order) : null, 'draftRevision' => $order->draftRevision()->where('revision_no', '>', 0)->first()];
        }
        $plan = $order->planningData();
        $items = collect($plan['items']);
        $services = Service::query()->whereKey($items->pluck('service_id')->all())->get()->keyBy('id');
        $types = AssetType::query()->whereKey($items->pluck('asset_type_id')->filter()->all())->get()->keyBy('id');
        $assets = Asset::query()->where('customer_id', $order->customer_id)->whereKey($items->pluck('asset_id')->filter()->all())->get()->keyBy('id');
        $locations = CustomerLocation::query()->where('customer_id', $order->customer_id)->with('customer.primaryLocation')->get()->keyBy('id');
        foreach ($plan['items'] as &$line) {
            $line['service'] = $services->get($line['service_id']);
            $line['asset'] = $assets->get($line['asset_id']);
            $line['type'] = $types->get($line['asset_type_id']);
            $kind = $line['location_kind'] ?? null;
            $inherits = $kind === 'inherit' || ($kind === null && empty($line['customer_location_id']));
            $effectiveKind = $inherits ? $revision->default_location_kind : $kind;
            $id = $inherits ? $revision->default_location_id : ($line['customer_location_id'] ?? null);
            $name = $inherits ? $revision->default_location_name : ($line['location_name'] ?? null);
            $line['location'] = ExecutionLocation::snapshot($effectiveKind, $locations->get($id), $name, app(TenantContext::class)->tenant(), 'location');
        }

        return $commercial + ['draft' => true, 'plan' => $plan + [
            'customer' => $order->customer, 'contact' => CustomerContact::query()->where('customer_id', $order->customer_id)->find($revision->customer_contact_id),
            'location' => ExecutionLocation::snapshot($revision->default_location_kind, $revision->location, $revision->default_location_name, app(TenantContext::class)->tenant(), 'location'), 'coordinator' => $order->coordinator?->user->name,
        ]];
    }

    public function finalDispositionAction(): Action
    {
        return Action::make('finalDisposition')->authorize(fn () => Gate::allows('reconcile', $this->record))
            ->slideOver()->modalHeading(fn (array $arguments) => ($arguments['target'] ?? '') === 'document' ? 'Destinação do documento' : 'Destinação do saldo planejado')
            ->modalSubmitActionLabel('Registrar destinação')->unsavedChangesAlert()
            ->schema(function (array $arguments) {
                $document = ($arguments['target'] ?? '') === 'document';
                $fields = [
                    Select::make('disposition')->label('Destinação')->options($document ? ['waived' => 'Dispensar documento', 'not_publish' => 'Não publicar'] : ['waived' => 'Dispensar saldo', 'not_performed' => 'Não realizado', 'substituted' => 'Substituído'])->required()->live(),
                ];
                if (! $document) {
                    $line = $this->record->releasedRevision->items()->findOrFail((int) ($arguments['id'] ?? 0));
                    $fields[] = TextInput::make('quantity')->label('Quantidade')->numeric()->minValue(0.001)->required()->default($arguments['remaining'] ?? null);
                    $fields[] = Select::make('discrepancy_id')->label('Substituição conciliada')->options(fn () => $this->record->executionDiscrepancies()->where('kind', 'substitution')->where('status', 'resolved')->where('blocking_status', 'non_blocking')->whereHas('plannedItem', fn ($q) => $q->where('lineage_key', $line->lineage_key))->with('executionItem')->get()->mapWithKeys(fn ($d) => [$d->id => '#'.$d->id.' · '.($d->executionItem?->asset_snapshot['tag'] ?? $d->executionItem?->asset_snapshot['internal_code'] ?? 'Equipamento')])->all())
                        ->visible(fn (Get $get) => $get('disposition') === 'substituted')->required();
                }

                return [...$fields,
                    Textarea::make('reason')->label('Justificativa')->required()->maxLength(10000)->rows(3),
                    Section::make('Autorização obtida')->schema([
                        TextInput::make('authorized_by_name')->label('Quem autorizou')->required()->maxLength(255),
                        DateTimePicker::make('occurred_at')->label('Data e hora reais ('.app(TenantContext::class)->tenant()->timezone.')')->seconds(false)->format('Y-m-d H:i:s')->required(),
                        Select::make('method')->label('Meio')->options(ReleaseWorkOrder::METHODS)->required(),
                        TextInput::make('reference')->label('Referência da autorização')->required()->maxLength(255),
                    ]),
                ];
            })
            ->action(function (array $data, array $arguments) {
                try {
                    if (($arguments['target'] ?? '') === 'planning') {
                        $data['expected_remaining'] = $arguments['remaining'] ?? null;
                    }
                    app(RecordFinalDisposition::class)->execute(Filament::auth()->user(), $this->record, (int) ($arguments['revision'] ?? 0), (string) ($arguments['target'] ?? ''), (int) ($arguments['id'] ?? 0), $data);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                Notification::make()->success()->title('Destinação registrada')->send();
            });
    }

    public function reverseDispositionAction(): Action
    {
        return Action::make('reverseDisposition')->authorize(fn () => Gate::allows('reconcile', $this->record))
            ->requiresConfirmation()->modalHeading('Reverter destinação?')->modalDescription('A decisão anterior ficará no histórico. O saldo ou documento voltará à avaliação.')
            ->modalSubmitActionLabel('Reverter destinação')->color('danger')
            ->schema([Textarea::make('reason')->label('Motivo da reversão')->required()->maxLength(10000)])
            ->action(function (array $data, array $arguments) {
                try {
                    app(RecordFinalDisposition::class)->reverse(Filament::auth()->user(), $this->record, (string) ($arguments['target'] ?? ''), (int) ($arguments['id'] ?? 0), $data['reason']);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                Notification::make()->success()->title('Destinação revertida')->send();
            });
    }

    public function completeOrderAction(): Action
    {
        return Action::make('completeOrder')->authorize(fn () => Gate::allows('close', $this->record))
            ->requiresConfirmation()->modalHeading('Concluir ordem de serviço?')
            ->modalDescription('A OS será encerrada e ficará disponível para consulta. Novas execuções, destinações, revisões e movimentações físicas ficam impedidas.')
            ->modalSubmitActionLabel('Confirmar encerramento')->schema([Textarea::make('reason')->label('Justificativa do encerramento')->required()->maxLength(10000)])
            ->action(function (array $data, array $arguments) {
                try {
                    $order = app(CompleteWorkOrder::class)->execute(Filament::auth()->user(), $this->record, (int) ($arguments['revision'] ?? 0), $data['reason']);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                Notification::make()->success()->title('OS concluída')->send();
                $this->redirect(WorkOrderResource::getUrl('view', ['record' => $order, 'tab' => 'closure']));
            });
    }

    public function createRevisionAction(): Action
    {
        return Action::make('createRevision')->label('Criar revisão')->color('gray')->icon('heroicon-o-document-duplicate')
            ->visible(fn () => Gate::allows('revise', $this->record) && ! $this->record->draftRevision()->exists())
            ->authorize(fn () => Gate::allows('revise', $this->record))->slideOver()->unsavedChangesAlert()
            ->modalHeading('Criar nova revisão da OS')->modalDescription('O planejamento vigente será copiado para uma nova revisão em elaboração. A numeração da OS será preservada.')
            ->modalSubmitActionLabel('Criar revisão')
            ->fillForm(fn (array $arguments) => ['registration_key' => (string) Str::uuid(), 'difference_ids' => isset($arguments['difference']) && Gate::allows('reconcile', $this->record) ? [(int) $arguments['difference']] : []])
            ->schema([
                Hidden::make('registration_key')->required(),
                Textarea::make('reason')->label('Justificativa da revisão')->required()->maxLength(10000)->rows(3),
                Select::make('difference_ids')->label('Divergências relacionadas')->multiple()->searchable()->visible(fn () => Gate::allows('reconcile', $this->record))
                    ->options(fn () => $this->record->executionDiscrepancies()->where('status', 'in_review')->whereHas('latestEvent', fn ($q) => $q->where('requires_revision', true))->with('executionItem')->get()->mapWithKeys(fn ($difference) => [$difference->id => $difference->label().' · '.($difference->executionItem?->asset_snapshot['tag'] ?? $difference->executionItem?->asset_snapshot['internal_code'] ?? 'Ocorrência '.$difference->execution_item_id)])->all()),
            ])->action(function (array $data) {
                try {
                    $revision = app(ManageWorkOrderRevisions::class)->create(Filament::auth()->user(), $this->record, $data['registration_key'], $data['reason'], $data['difference_ids'] ?? []);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                Notification::make()->success()->title('Revisão '.$revision->displayNumber().' criada')->send();
                $this->redirect(WorkOrderResource::getUrl('revision', ['record' => $this->record, 'revision' => $revision->id]));
            });
    }

    public function reconcileDiscrepancyAction(): Action
    {
        $reopening = fn (Get $get) => $get('decision') === DiscrepancyDecision::Reopen->value;
        $accepting = fn (Get $get) => $get('decision') === DiscrepancyDecision::Accept->value;
        $hasAuthorization = fn (Get $get) => ! $reopening($get) && filled($get('authorization_decision')) && $get('authorization_decision') !== 'reuse';

        return Action::make('reconcileDiscrepancy')->label('Avaliar divergência')
            ->authorize(fn () => Gate::allows('reconcile', $this->record))
            ->slideOver()->modalWidth(Width::TwoExtraLarge)->unsavedChangesAlert()
            ->modalHeading(fn (array $arguments) => $this->difference($arguments)->label())
            ->modalDescription('Registre a decisão e seu alcance. A aceitação exige autorização de escopo registrada e o certificado continua sujeito à aprovação técnica.')
            ->modalSubmitActionLabel('Registrar decisão')
            ->fillForm(function (array $arguments) {
                $difference = $this->difference($arguments);

                return ['decision' => $difference->status === 'resolved' ? 'reopen' : 'assess',
                    'impact' => $difference->impact === 'unclassified' ? null : $difference->impact,
                    'scope' => $difference->scope, 'requires_revision' => $difference->latestEvent ? (int) $difference->latestEvent->requires_revision : null,
                    'requires_commercial_acceptance' => $difference->latestEvent ? (int) $difference->latestEvent->requires_commercial_acceptance : null, 'affected_item_ids' => $difference->affectedItems()->pluck('execution_item_id')->reject(fn ($id) => $id === $difference->execution_item_id)->all()];
            })
            ->schema(function (array $arguments) use ($reopening, $accepting, $hasAuthorization) {
                $difference = $this->difference($arguments);

                return [
                    Select::make('decision')->label('Decisão')->options(function () use ($difference) {
                        $resolved = $difference->status === 'resolved';

                        return collect(DiscrepancyDecision::cases())->filter(fn ($decision) => ($decision === DiscrepancyDecision::Reopen) === $resolved)->mapWithKeys(fn ($decision) => [$decision->value => $decision->getLabel()])->all();
                    })->required()->live(),
                    Grid::make(['default' => 1, 'sm' => 2])->schema([
                        Select::make('impact')->label('Impacto')->options(ExecutionDiscrepancy::impactOptions())->required(),
                        Select::make('scope')->label('O que deve ficar bloqueado?')->options(['items' => 'Execuções afetadas', 'whole_order' => 'Toda a OS'])->required()->live(),
                        Select::make('requires_commercial_acceptance')->label('Revisar proposta / obter novo aceite comercial?')->options([0 => 'Não', 1 => 'Sim'])->required()
                            ->helperText('Mudança nas condições acordadas com o cliente.'),
                        Select::make('requires_revision')->label('Revisar o planejamento da OS?')->options([0 => 'Não', 1 => 'Sim'])->required()
                            ->helperText('Mantenha em avaliação até liberar a revisão necessária.'),
                    ])->visible(fn (Get $get) => ! $reopening($get)),
                    Select::make('affected_item_ids')->label('Outras execuções afetadas')->multiple()->searchable()
                        ->options(function () use ($difference) {
                            return $this->record->executionItems()->whereKeyNot($difference->execution_item_id)->orderBy('id')->get()->mapWithKeys(fn ($item) => [$item->id => '#'.$item->id.' · '.($item->asset_snapshot['tag'] ?? $item->asset_snapshot['internal_code'] ?? 'Sem equipamento').' · '.$item->service_snapshot['name']])->all();
                        })->helperText('A execução que originou a divergência já está incluída. Selecione outras somente quando o impedimento também se aplica a elas.')
                        ->visible(fn (Get $get) => ! $reopening($get) && $get('scope') === 'items'),
                    Select::make('matched_planned_item_id')->label('Item planejado relacionado à decisão')->searchable()
                        ->options(fn () => WorkOrderRevisionItem::query()->where('customer_id', $this->record->customer_id)
                            ->where('work_order_revision_id', $difference->reference_revision_id)->orderBy('line_no')->get()->mapWithKeys(fn ($line) => [$line->id => 'Item '.$line->line_no.' · '.$line->planning_snapshot['service']['name'].' · '.($line->planning_snapshot['asset']['tag'] ?? $line->planning_snapshot['type']['name'] ?? 'Serviço por quantidade')])->all())
                        ->helperText('Opcional. A relação fica no histórico da decisão e a revisão liberada conserva o seu planejamento.')->visible($accepting),
                    Textarea::make('reason')->label('Justificativa da decisão')->required()->maxLength(10000)->rows(3)
                        ->helperText(fn (Get $get) => $get('scope') === 'whole_order' ? 'Explique por que o impedimento alcança todos os certificados da OS.' : null),
                    Section::make('Autorização de escopo')->schema([
                        Select::make('authorization_decision')->label('Autorização obtida')->options(function (Get $get) use ($accepting, $difference) {
                            if (! $accepting($get)) {
                                return ['authorized' => 'Autorizada', 'refused' => 'Recusada', 'acknowledged' => 'Ciência registrada'];
                            }
                            $latest = $difference->events()->whereNotNull('authorization_id')->with('authorization')->latest('id')->first();

                            return ['authorized' => 'Registrar autorização'] + ($latest?->authorization?->decision === 'authorized' ? ['reuse' => 'Utilizar última autorização registrada'] : []);
                        })
                            ->required($accepting)->live()->visible(fn (Get $get) => ! $reopening($get)),
                        TextInput::make('authorized_by_name')->label('Quem autorizou ou respondeu')->required()->maxLength(255)->visible($hasAuthorization),
                        DateTimePicker::make('authorization_occurred_at')->label('Data e hora reais ('.app(TenantContext::class)->tenant()->timezone.')')->seconds(false)->format('Y-m-d H:i:s')->required()->visible($hasAuthorization)
                            ->helperText('Informe quando a autorização ocorreu, inclusive quando obtida após o serviço.'),
                        Select::make('authorization_method')->label('Meio')->options(ReleaseWorkOrder::METHODS + ['verbal' => 'Registro verbal'])->required()->visible($hasAuthorization),
                        Textarea::make('authorization_scope')->label('Escopo autorizado ou informado')->required()->maxLength(10000)->rows(2)->visible($hasAuthorization),
                        TextInput::make('authorization_reference')->label('Referência da autorização')->maxLength(255)->visible($hasAuthorization)->helperText('Informe a referência ou anexe a evidência correspondente.'),
                    ])->visible(fn (Get $get) => ! $reopening($get)),
                    FileUpload::make('evidence')->label('Evidência da decisão (opcional)')->storeFiles(false)->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg'])->maxSize(10240),
                ];
            })
            ->action(function (array $data, array $arguments) {
                $difference = $this->difference($arguments);
                try {
                    app(ReconcileDiscrepancy::class)->execute(Filament::auth()->user(), $this->record, $difference->id, (int) ($arguments['event'] ?? 0), Arr::except($data, ['evidence']), $data['evidence'] ?? null);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                Notification::make()->success()->title('Decisão registrada')->send();
            });
    }

    public function discrepancyHistoryAction(): Action
    {
        return Action::make('discrepancyHistory')->authorize(fn () => Gate::allows('view', $this->record))
            ->slideOver()->modalWidth(Width::TwoExtraLarge)->modalHeading('Histórico da divergência')
            ->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
            ->modalContent(function (array $arguments) {
                $difference = $this->difference($arguments);
                $events = $difference->events()->with(['actor.user', 'authorization', 'evidence', 'matchedPlan', 'reconciledRevision', 'discrepancy'])->latest('id')->get();

                return view('filament.work-orders.discrepancy-history', ['difference' => $difference, 'events' => $events, 'timezone' => app(TenantContext::class)->tenant()->timezone]);
            });
    }

    private function difference(array $arguments): ExecutionDiscrepancy
    {
        Gate::authorize('view', $this->record);

        return $this->record->executionDiscrepancies()->findOrFail((int) ($arguments['difference'] ?? 0));
    }

    public function needsCommercialApplication(): bool
    {
        $acceptance = $this->record->latestCommercialAcceptance()->first();
        if (! $acceptance) {
            return false;
        }
        $application = $acceptance->latestApplication;

        return ! $application || $application->revision->status === 'abandoned'
            || ($application->revision->status === 'draft' && ! ProposalOperationalPlan::matches($application->revision, $acceptance->proposalRevision));
    }

    public function applyCommercialAction(): Action
    {
        return Action::make('applyCommercial')->label('Aplicar aceite comercial')->icon('heroicon-o-link')
            ->visible(fn () => $this->needsCommercialApplication() && Gate::allows($this->record->operational_status === WorkOrderStatus::Draft ? 'update' : 'revise', $this->record))
            ->authorize(fn () => Gate::allows($this->record->operational_status === WorkOrderStatus::Draft ? 'update' : 'revise', $this->record))
            ->requiresConfirmation()->modalHeading('Aplicar o planejamento comercial aprovado?')
            ->modalDescription('O planejamento e as responsabilidades do rascunho serão ajustados à proposta aprovada. As execuções, os recebimentos e as revisões liberadas serão preservados.')
            ->modalSubmitActionLabel('Aplicar')
            ->schema([Hidden::make('acceptance_id')->default(fn () => $this->record->latestCommercialAcceptance()->value('id'))])
            ->action(function (Action $action, array $data) {
                try {
                    $revision = app(ApplyCommercialAcceptance::class)->execute(Filament::auth()->user(), $this->record, (int) $data['acceptance_id']);
                } catch (ValidationException $failure) {
                    Notification::make()->danger()->persistent()->title('Planejamento comercial pendente')->body($failure->getMessage())->send();
                    $action->halt();
                }
                Notification::make()->success()->title('Planejamento comercial aplicado')->send();
                $this->redirect($revision->revision_no > 0
                    ? WorkOrderResource::getUrl('revision', ['record' => $this->record, 'revision' => $revision->id])
                    : WorkOrderResource::getUrl('view', ['record' => $this->record]));
            });
    }

    protected function getHeaderActions(): array
    {
        $back = ServiceCaseResource::forSource($this->record, 'documentos');

        return [
            Action::make('case')->label('Voltar ao atendimento')->color('gray')->url($back)->visible((bool) $back),
            $this->applyCommercialAction(),
            $this->createRevisionAction(),
            Action::make('registerExecution')->label('Registrar execução')->icon('heroicon-m-plus')
                ->visible(fn () => $this->tab !== 'executions' && Gate::allows('recordExecution', $this->record))
                ->url(fn () => WorkOrderResource::getUrl('execution-item', ['record' => $this->record])),
            Action::make('equipmentReceipts')->label('Recebimento')->icon('heroicon-o-inbox-arrow-down')->color('gray')
                ->visible(fn () => AssetCustodyEventResource::canViewAny())
                ->url(fn () => AssetCustodyEventResource::getUrl('index', ['filters' => ['work_order_id' => ['value' => $this->record->id]]])),
            EditAction::make()->label('Editar rascunho')->color('gray'),
            Action::make('release')->label('Liberar OS')->icon('heroicon-m-check-circle')
                ->visible(fn () => $this->record->operational_status === WorkOrderStatus::Draft)
                ->authorize('release')->disabled(fn () => app(CommercialReleaseGuard::class)->initialBlocker($this->record) !== null)->tooltip(fn () => app(CommercialReleaseGuard::class)->initialBlocker($this->record))->requiresConfirmation()->modalHeading('Liberar a revisão 00?')
                ->modalDescription(fn () => $this->record->origin === 'proposal' ? 'Confirme o planejamento e o aceite comercial registrado. A OS receberá seu número definitivo e ficará liberada para execução.' : 'Confirme a autorização fictícia para todo o escopo conferido. A OS receberá o número definitivo e esta revisão ficará bloqueada para edição.')
                ->modalSubmitActionLabel('Confirmar liberação')->closeModalByClickingAway(false)->unsavedChangesAlert()
                ->schema(fn () => $this->record->origin === 'proposal' ? [] : [
                    TextInput::make('authorized_by_name')->label('Quem autorizou')->maxLength(255)->required(),
                    Select::make('method')->label('Meio da autorização')->options(ReleaseWorkOrder::METHODS)->required(),
                    DateTimePicker::make('occurred_at')->label(fn () => 'Data e hora da autorização ('.app(TenantContext::class)->tenant()->timezone.')')->seconds(false)->format('Y-m-d H:i:s')->required(),
                    TextInput::make('reference')->label('Referência da autorização')->placeholder('Ex. PED-DEMO-01')->maxLength(255)->required(),
                ])->action(function (Action $action, array $data) {
                    try {
                        $opened = app(ReleaseWorkOrder::class)->execute(Filament::auth()->user(), $this->record, $this->fingerprint, $data);
                    } catch (ValidationException $failure) {
                        if (Arr::only($failure->errors(), ['authorized_by_name', 'occurred_at', 'method', 'reference'])) {
                            throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                        }
                        Notification::make()->danger()->persistent()->title('Não foi possível liberar')->body(implode(' ', Arr::flatten($failure->errors())))->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title('OS liberada')->body($opened->number->display_number.' · Revisão 00')->send();
                    $this->redirect(WorkOrderResource::getUrl('view', ['record' => $opened]));
                }),
        ];
    }
}
