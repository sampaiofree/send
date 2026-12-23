<?php

namespace App\Filament\Resources\ServiceCaseResource\Pages;

use App\Actions\ServiceCases\EditCase;
use App\Actions\ServiceCases\StartCaseReceipt;
use App\Actions\WorkOrders\GenerateOrderPdf;
use App\Enums\PermissionKey;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\CustomerRequestResource\HandlesRequestActions;
use App\Filament\Resources\CustomerRequestResource\Pages\EditCustomerRequest;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ProposalResource\Pages\EditCaseProposal;
use App\Filament\Resources\ProposalResource\Pages\EditProposal;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Resources\WorkOrderResource\Pages\EditWorkOrder;
use App\Filament\Support\CaseNavigation;
use App\Filament\Support\CaseProposalSheet;
use App\Filament\Support\CaseWorkOrderSheet;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\IssueProposalAction;
use App\Filament\Support\ReleasesWorkOrder;
use App\Filament\Support\RendersPermissionSnapshot;
use App\Models\Certificate;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\WorkOrder;
use App\Services\ServiceCases\CaseAccess;
use App\Services\ServiceCases\CaseFlow;
use App\Services\ServiceCases\CaseImpact;
use App\Services\ServiceCases\RevisionConfirmation;
use App\Services\Tenancy\TenantContext;
use App\Services\WorkOrders\ProposalOperationalPlan;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

class ViewServiceCase extends ViewRecord
{
    use HandlesCancellations, HandlesRequestActions, ShowsCaseAdvance {
        ShowsCaseAdvance::submitRequestAction insteadof HandlesRequestActions;
        HandlesRequestActions::submitRequestAction as private originalSubmitRequest;
        HandlesCancellations::cancelRequestAction insteadof HandlesRequestActions;
        HandlesRequestActions::cancelRequestAction as private cancelOriginalRequest;
    }
    use ReleasesWorkOrder;
    use RendersPermissionSnapshot;

    protected static string $resource = ServiceCaseResource::class;

    protected string $view = 'filament.service-cases.view';

    #[Url(as: 'aba')]
    public string $tab = 'fluxo';

    #[Url(as: 'subaba')]
    public string $proposalTab = '';

    #[Locked]
    public bool $editingRequest = false;

    #[Locked]
    public int $version;

    #[Locked]
    public ?int $planId = null;

    #[Locked]
    public ?string $proposalFingerprint = null;

    #[Locked]
    public ?string $orderFingerprint = null;

    protected function fillForm(): void
    {
        $this->version = $this->record->version;
        [$request, $proposal, $order] = $this->records();
        $this->requestVersion = $request?->version;
        $this->orderFingerprint = null;
        if ($this->tab === 'os' && $order?->operational_status === WorkOrderStatus::Draft && Gate::allows('release', $order)) {
            $this->orderFingerprint = $order->fingerprint();
        }
        $this->planId = $order?->current_released_revision_id;
        $this->proposalFingerprint = $this->tab === 'proposta' && $this->proposalTab === 'visualizar'
            ? $proposal?->draftRevision?->fingerprint() : null;
    }

    private function records(): array
    {
        $access = new CaseAccess(auth()->user());
        $this->record->loadMissing($access->relations());

        return $access->records($this->record);
    }

    protected function requestForActions(): ?CustomerRequest
    {
        return $this->records()[0];
    }

    protected function afterRequestAction(): void
    {
        $this->editingRequest = false;
        $this->refreshCaseSummary();
    }

    #[On('case-custody-saved')]
    #[On('case-items-saved')]
    public function refreshCaseSummary(): void
    {
        $this->record->refresh();
        $this->fillForm();
    }

    public function getTitle(): string
    {
        return 'Atendimento #'.$this->record->display_number;
    }

    public function getBreadcrumbs(): array
    {
        return [ServiceCaseResource::getUrl('index', session(ServiceCaseResource::listKey(), [])) => 'Atendimentos', '#'.$this->record->display_number];
    }

    public function getSubheading(): string
    {
        return implode(' · ', array_filter([
            CaseAccess::stageLabel(...$this->records()),
            $this->record->customer->legal_name,
            $this->record->created_at->timezone(app(TenantContext::class)->tenant()->timezone)->format('d/m/Y'),
            $this->record->owner->user->name,
        ]));
    }

    public function editRequestAction(): Action
    {
        return Action::make('editRequest')->label('Editar')->labeledFrom('sm')->color('gray')->size('sm')->icon('heroicon-o-pencil-square')
            ->extraAttributes(['aria-label' => 'Editar solicitante e local'])
            ->authorize(fn () => $this->tab === 'atendimento' && ! $this->editingRequest
                && ($request = $this->requestForActions()) && CustomerRequestResource::canEditCaseDetails($this->record, $request))
            ->action(function () {
                $this->editingRequest = true;
            });
    }

    public function customerDetailsAction(): Action
    {
        return Action::make('customerDetails')->label('Dados do cliente')->button()->color('gray')->size('sm')
            ->icon('heroicon-o-identification')->labeledFrom('sm')->extraAttributes(['aria-label' => 'Ver dados do cliente'])
            ->authorize(fn () => $this->tab === 'atendimento' && ! $this->editingRequest && Gate::allows('view', $this->record->customer))
            ->slideOver()->modalWidth(Width::TwoExtraLarge)->modalHeading('Dados do cliente')->modalIcon('heroicon-o-identification')
            ->stickyModalHeader()->stickyModalFooter()->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
            ->extraModalFooterActions([
                Action::make('openCustomer')->label('Abrir cadastro')->icon('heroicon-m-arrow-top-right-on-square')
                    ->authorize(fn () => Gate::allows('view', $this->record->customer))
                    ->url(fn () => CustomerResource::getUrl('view', ['record' => $this->record->customer]))->openUrlInNewTab(),
            ])
            ->modalContent(function () {
                $customer = $this->record->customer;
                Gate::authorize('view', $customer);

                return view('filament.service-cases.customer-details', [
                    'customer' => $customer,
                    'contacts' => $customer->contacts()->orderByDesc('active')->orderByDesc('is_primary')->orderBy('name')->get(),
                    'locations' => $customer->locations()->when($customer->primary_location_id, fn ($query, $id) => $query->whereKeyNot($id))
                        ->with('locationType')->orderByDesc('active')->orderBy('name')->get(),
                ]);
            });
    }

    private function editLinks(string $tab, ?CustomerRequest $request, ?Proposal $proposal, ?WorkOrder $order): array
    {
        $proposalEdit = match (true) {
            $proposal && Gate::allows('update', $proposal) => ProposalResource::getUrl('edit', ['record' => $proposal, 'aba' => $tab]),
            $proposal && Gate::allows('revise', $proposal) => ProposalResource::getUrl('case-edit', ['record' => $proposal, 'aba' => $tab]),
            default => null,
        };
        $orderEdit = $order && Gate::allows('update', $order)
            ? WorkOrderResource::getUrl('edit', ['record' => $order, 'aba' => $tab]) : null;
        $requestEdit = $request && CustomerRequestResource::canEdit($request);
        $items = match (true) {
            (bool) $proposalEdit => $proposal->draftRevision ? EditProposal::class : EditCaseProposal::class,
            (bool) $proposal => null,
            (bool) $order => $orderEdit ? EditWorkOrder::class : null,
            $requestEdit => EditCustomerRequest::class,
            default => null,
        };

        return [
            'request' => $this->editingRequest && $tab === 'atendimento' && $request && CustomerRequestResource::canEditCaseDetails($this->record, $request),
            'contact' => $proposalEdit ? $proposalEdit.'#case-contact' : null,
            'items' => $items,
            'terms' => $proposalEdit ? $proposalEdit.'#case-terms' : null,
            'proposal' => $tab === 'proposta' && $this->record->allowsChanges() && $proposalEdit ? $items : null,
            'order' => $orderEdit,
        ];
    }

    public function issueAction(): Action
    {
        $proposal = $this->records()[1];
        if ($this->tab !== 'proposta' || $this->proposalTab !== 'visualizar' || ! $this->proposalFingerprint
            || ! $this->record->allowsChanges() || ! $proposal?->draftRevision || $this->record->commercial_changes) {
            return Action::make('issue')->hidden();
        }

        return IssueProposalAction::make($proposal, $proposal->draftRevision, $this->proposalFingerprint,
            ServiceCaseResource::getUrl('view', ['record' => $this->record, 'aba' => 'proposta']))
            ->label('Gerar proposta')->modalSubmitActionLabel('Gerar proposta');
    }

    public function releaseAction(): Action
    {
        $order = $this->records()[2];
        if ($this->tab !== 'os' || ! $this->orderFingerprint || $order?->operational_status !== WorkOrderStatus::Draft) {
            return Action::make('release')->hidden();
        }

        $blocker = $this->releaseBlocker($order);

        return $this->initialReleaseAction($order, $this->orderFingerprint,
            ServiceCaseResource::getUrl('view', ['record' => $this->record, 'aba' => 'os']))
            ->disabled(filled($blocker))->tooltip($blocker)
            ->label('Liberar OS')->modalHeading('Liberar a OS para execução?');
    }

    public function generatePdfAction(): Action
    {
        return Action::make('generatePdf')->label('Gerar PDF da OS')->action(function (array $arguments) {
            $order = $this->records()[2];
            abort_unless($order, 403);
            $revision = $order->revisions()->findOrFail($arguments['revision']);
            try {
                app(GenerateOrderPdf::class)->execute(auth()->user(), $revision->document()->sole()->id);
                $this->redirect(ServiceCaseResource::getUrl('view', ['record' => $this->record, 'aba' => 'documentos']));
            } catch (AuthorizationException $e) {
                throw $e;
            } catch (\Throwable $e) {
                report($e);
                Notification::make()->danger()->persistent()->title('PDF indisponível')->body('A revisão foi preservada. Tente gerar o arquivo novamente.')->send();
            }
        });
    }

    public function startReceiptAction(): Action
    {
        return Action::make('startReceipt')->label('Iniciar recebimento')->requiresConfirmation()->modalHeading('Iniciar recebimento para a proposta direta?')
            ->modalDescription('Será criado o registro de custódia do pedido. Cada entrada física será registrada separadamente.')->modalSubmitActionLabel('Iniciar recebimento')
            ->action(function () {
                app(StartCaseReceipt::class)->execute(auth()->user(), $this->record->id);
                $this->redirect(ServiceCaseResource::getUrl('view', ['record' => $this->record, 'aba' => 'recebimento']));
            });
    }

    #[Locked]
    public ?array $planningNotice = null;

    private function savePlan(array $data, ?string $confirmed = null): void
    {
        try {
            $this->change(fn () => app(EditCase::class)->planning(auth()->user(), $this->record->id, $this->version, $this->planId, $data, $confirmed));
        } catch (RevisionConfirmation $notice) {
            $this->planningNotice = ['data' => $data, 'signature' => $notice->signature, 'changes' => $notice->changes];
            $this->mountAction('confirmPlanning');
        }
    }

    public function followUpAction(): Action
    {
        $order = $this->records()[2];

        return DrawerDiscard::protect(Action::make('followUp')->label('Acompanhamento interno')->color('gray')->size('sm')
            ->authorize(fn () => $order && Gate::any(['update', 'revise'], $order))
            ->slideOver()->modalDescription('Estes dados são exclusivos da ficha. Não aparecem na proposta ou na OS e não exigem revisão.')
            ->fillForm(fn () => $this->record->only(['internal_assignee_id', 'internal_delivery_date']))
            ->schema([
                Select::make('internal_assignee_id')->label('Responsável interno')->options(fn () => WorkOrderResource::coordinators())
                    ->visible(fn () => Gate::allows('assign', WorkOrder::class))->searchable(),
                DatePicker::make('internal_delivery_date')->label('Previsão interna de entrega'),
            ])->modalSubmitActionLabel('Salvar')
            ->action(fn (array $data) => $this->change(fn () => app(EditCase::class)->followUp(auth()->user(), $this->record->id, $this->version, $data))),
            'Descartar alterações?', 'O acompanhamento interno permanecerá como estava.', 'Descartar alterações');
    }

    public function planningAction(): Action
    {
        $o = $this->records()[2];

        return DrawerDiscard::protect(Action::make('planning')->label('Editar')->extraAttributes(['aria-label' => 'Editar planejamento'])->icon('heroicon-o-pencil-square')->color('gray')->size('sm')->slideOver()->modalSubmitActionLabel('Salvar alterações')
            ->authorize(fn () => $o && Gate::allows('revise', $o) && ! $o->draftRevision)
            ->modalHeading('Editar planejamento da OS')
            ->modalDescription('Os campos abaixo aparecem no PDF da OS. Alterá-los exige uma revisão antes de substituir o planejamento liberado.')
            ->registerModalActions([
                Action::make('confirmPlanning')->requiresConfirmation()
                    ->authorize(fn () => $this->planningNotice && $o && Gate::allows('revise', $o))
                    ->modalHeading('A OS precisará de revisão')->modalDescription('Confira as alterações antes de salvar.')
                    ->modalContent(fn () => view('filament.service-cases.revision-notice', ['proposal' => false, 'order' => true, 'changes' => $this->planningNotice['changes']]))
                    ->modalSubmitActionLabel('Confirmar e salvar')->modalCancelActionLabel('Continuar editando')
                    ->cancelParentActions('planning')
                    ->action(fn () => $this->savePlan($this->planningNotice['data'], $this->planningNotice['signature'])),
            ])
            ->fillForm(fn () => $this->record->planning_changes['data'] ?? CaseImpact::planning($o->releasedRevision))
            ->schema([
                Select::make('coordinator_membership_id')->label('Responsável')->options(fn () => WorkOrderResource::coordinators())->visible(fn () => Gate::allows('assign', WorkOrder::class))->required(),
                DatePicker::make('expected_start_date')->label('Previsão de início'),
                DatePicker::make('expected_delivery_date')->label('Previsão de entrega')->rule(fn (Get $get) => filled($get('expected_start_date')) ? 'after_or_equal:'.$get('expected_start_date') : null),
                Textarea::make('notes')->label('Observação interna do laboratório')->helperText('Esta observação é impressa na OS.'),
            ])->action(fn (array $data) => $this->savePlan($data)),
            'Descartar alterações?', 'As alterações não salvas serão perdidas.', 'Descartar alterações');
    }

    public function prepareProposalAction(): Action
    {
        return $this->prepare(true);
    }

    public function prepareOrderAction(): Action
    {
        return $this->prepare(false);
    }

    private function prepare(bool $commercial): Action
    {
        return Action::make($commercial ? 'prepareProposal' : 'prepareOrder')->label($commercial ? 'Preparar revisão da proposta' : 'Preparar revisão da OS')
            ->schema([Textarea::make('reason')->label('Justificativa')->required()->maxLength(10000)])
            ->modalSubmitActionLabel('Preparar revisão')
            ->action(fn (array $data) => $this->change(fn () => app(EditCase::class)->prepare(auth()->user(), $this->record->id, $this->version, $commercial, $data['reason'])));
    }

    private function change(callable $operation): void
    {
        try {
            $operation();
        } catch (ValidationException $e) {
            if (! isset($e->errors()['revision'])) {
                throw $e;
            }
            Notification::make()->danger()->persistent()->title('Confira a revisão')->body($e->getMessage())->send();

            return;
        }
        Notification::make()->success()->title('Atendimento atualizado')->send();
        $this->redirect(ServiceCaseResource::getUrl('view', ['record' => $this->record, 'aba' => $this->tab]));
    }

    protected function getViewData(): array
    {
        $case = $this->record;
        Gate::authorize('view', $case);
        [$request,$proposal,$order] = $this->records();
        $direct = $case->allowsChanges() && $proposal && ! $order && ! $case->customer_request_id && Gate::allows('create', CustomerRequest::class) && Gate::allows(PermissionKey::CustodyRecord->value) && Proposal::whereKey($proposal->id)->pendingFirstAcceptance()->exists();
        $tabs = CaseNavigation::areas($request, $proposal, $order, $direct);
        $active = isset($tabs[$this->tab]) ? $this->tab : array_key_first($tabs);
        CaseNavigation::register($case, $tabs, $active);
        $edit = in_array($active, ['atendimento', 'itens', 'proposta', 'os'], true)
            ? $this->editLinks($active, $request, $proposal, $order) : [];
        $zone = app(TenantContext::class)->tenant()->timezone;
        $issued = $proposal?->currentRevision;
        $working = $proposal?->draftRevision ?? $issued;
        $workingData = $working ? ($case->commercial_changes['data'] ?? CaseImpact::commercial($working)) : [];
        $approved = $proposal?->revisions()->where('status', 'approved')->latest('revision_no')->first();
        $released = $order?->releasedRevision;
        $contactName = $locationName = null;
        if ($active === 'atendimento') {
            $request?->loadMissing('files');
            if ($working) {
                $contactName = $workingData['customer_contact_id'] ? $case->customer->contacts()->whereKey($workingData['customer_contact_id'])->value('name') : null;
                $locationName = $workingData['customer_location_id'] ? $case->customer->locations()->whereKey($workingData['customer_location_id'])->value('name') : null;
            } else {
                $contactName = $request?->contact?->name ?? $released?->snapshot['contact']['name'] ?? null;
                $locationName = $request?->location?->name ?? $released?->snapshot['location']['name'] ?? null;
            }
        }
        $canPlan = $order && (Gate::allows('canViewDrafts', WorkOrder::class) || Gate::allows('revise', $order));
        $plan = $canPlan ? ($order->draftRevision ?? $released) : $released;
        $planning = $canPlan ? ($case->planning_changes['data'] ?? null) : null;
        $commercial = $issued ? CaseImpact::compare(CaseImpact::commercial($issued), $workingData) : [];
        $applicationPending = false;
        if ($proposal && $order && $acceptance = $order->latestCommercialAcceptance) {
            $application = $acceptance->latestApplication;
            $applicationPending = ! $application || $application->revision->status === 'abandoned' || ($application->revision->status === 'draft' && ! ProposalOperationalPlan::matches($application->revision, $acceptance->proposalRevision));
        }
        $operational = [];
        if ($released) {
            $appliedId = $proposal ? (ProposalOperationalPlan::appliedTerms($released)['revision_id'] ?? $order->source_proposal_revision_id) : null;
            if ($appliedId && $applied = $proposal->revisions()->find($appliedId)) {
                $operational = CaseImpact::compare(CaseImpact::commercial($applied), $workingData, true);
            }
            array_push($operational, ...CaseImpact::fields(CaseImpact::planning($released), $planning ?? CaseImpact::planning($plan), CaseImpact::PLAN));
        }
        if (! $case->allowsChanges() || $order?->operational_status === WorkOrderStatus::Cancelled) {
            $applicationPending = false;
            $operational = [];
            if (! $case->allowsChanges()) {
                $commercial = [];
            }
        }
        $flow = app(CaseFlow::class)->build($case, $tabs, $applicationPending, (bool) $commercial, (bool) $operational, currentOnly: $active !== 'fluxo');
        $showProposalForm = $active === 'proposta' && $edit['proposal'] && match ($this->proposalTab) {
            'informacoes' => true,
            'visualizar' => false,
            default => ! $issued || $proposal->draftRevision || $case->commercial_changes,
        };
        $current = $flow['current'];
        $advance = $case->allowsChanges() ? $this->caseAdvance($flow, $active, $showProposalForm) : null;
        $advanceDescription = $advance && ! $advance->isDisabled()
            ? $this->advanceDescription($current['advance'], $advance)
            : null;
        if ($active === 'fluxo') {
            return compact('case', 'active', 'zone', 'order', 'flow', 'tabs', 'advance', 'advanceDescription');
        }
        $lines = $workingData['items'] ?? $plan?->items->toArray() ?? $request?->items->toArray() ?? [];
        if ($proposal) {
            $frozen = collect($issued?->snapshot['items'] ?? [])->keyBy('line_no');
            foreach ($lines as $i => $line) {
                $original = $frozen->get($line['line_no'] ?? null);
                if ($original && $original['asset_id'] === $line['asset_id'] && $original['service_id'] === $line['service_id']) {
                    $lines[$i]['service_snapshot'] = $original;
                    if ($working->is($issued) && ! $case->commercial_changes && isset($original['location_source'])) {
                        $workingData['items'][$i]['location'] = $lines[$i]['location'] = $original['location'];
                    }
                }
            }
        }
        $sheet = match (true) {
            $active === 'proposta' && $working && ! $showProposalForm => CaseProposalSheet::data($case, $working, $workingData, $lines),
            $active === 'os' && $order && $plan => CaseWorkOrderSheet::data($case, $order, $released ?? $plan),
            default => null,
        };
        $certificates = collect();
        if ($active === 'documentos' || $active === 'historico') {
            $proposal?->load('revisions.creator.user', 'revisions.decision.actor.user', 'revisions.formalizer.user');
            $order?->load(['revisions' => fn ($query) => $query->when(! $canPlan, fn ($q) => $q->whereIn('status', ['released', 'superseded']))->with('document.file', 'creator.user', 'releaser.user')]);
            if ($order && Gate::allows('viewAny', Certificate::class)) {
                $certificates = Certificate::whereHas('item', fn ($q) => $q->where('work_order_id', $order->id))->with('number')->get();
            }
        }

        return compact('case', 'current', 'advance', 'advanceDescription', 'showProposalForm', 'edit', 'contactName', 'locationName', 'sheet', 'applicationPending', 'request', 'proposal', 'order', 'direct', 'zone', 'active', 'working', 'issued', 'released', 'approved', 'commercial', 'operational', 'plan', 'lines', 'workingData', 'planning', 'certificates');
    }
}
