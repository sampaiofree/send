<?php

namespace App\Filament\Resources\ServiceCaseResource\Pages;

use App\Actions\Proposals\CreateProposalRevision;
use App\Actions\ServiceCases\EditCase;
use App\Actions\ServiceCases\StartCaseReceipt;
use App\Actions\WorkOrders\GenerateOrderPdf;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\CustomerRequestResource\HandlesRequestActions;
use App\Filament\Resources\CustomerRequestResource\Pages\EditCustomerRequest;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ProposalResource\Pages\EditCaseProposal;
use App\Filament\Resources\ProposalResource\Pages\EditProposal;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Resources\WorkOrderResource\Pages\EditWorkOrder;
use App\Filament\Support\AppliesCommercialAcceptance;
use App\Filament\Support\CaseNavigation;
use App\Filament\Support\CaseProposalSheet;
use App\Filament\Support\CaseWorkOrderSheet;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\FormErrors;
use App\Filament\Support\IssueProposalAction;
use App\Filament\Support\ReleasesWorkOrder;
use App\Filament\Support\RendersPermissionSnapshot;
use App\Models\Certificate;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\WorkOrder;
use App\Services\Executions\CommercialNotices;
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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

class ViewServiceCase extends ViewRecord
{
    use AppliesCommercialAcceptance;
    use HandlesCancellations, HandlesRequestActions, ShowsCaseAdvance {
        ShowsCaseAdvance::submitRequestAction insteadof HandlesRequestActions;
        HandlesRequestActions::submitRequestAction as private originalSubmitRequest;
        HandlesCancellations::cancelRequestAction insteadof HandlesRequestActions;
        HandlesRequestActions::cancelRequestAction as private cancelOriginalRequest;
    }
    use ManagesCaseCustomer;
    use ManagesItemEquipment;
    use ReleasesWorkOrder;
    use RendersPermissionSnapshot;
    use StartsService;

    protected static string $resource = ServiceCaseResource::class;

    protected string $view = 'filament.service-cases.view';

    #[Url(as: 'aba')]
    public string $tab = 'fluxo';

    #[Url(as: 'subaba')]
    public string $subTab = '';

    #[Url(as: 'custodia')]
    public string $custodyPage = '';

    #[Url(as: 'retorno')]
    public string $returnTo = '';

    #[Locked]
    public bool $editingRequest = false;

    #[Locked]
    public bool $focusNotes = false;

    #[Locked]
    public int $version;

    #[Locked]
    public ?int $planId = null;

    #[Locked]
    public ?string $proposalFingerprint = null;

    #[Locked]
    public ?int $issuedRevisionId = null;

    #[Locked]
    public ?string $orderFingerprint = null;

    protected function fillForm(): void
    {
        $this->version = $this->record->version;
        [$request, $proposal, $order] = $this->records();
        $this->issuedRevisionId = $proposal?->current_revision_id;
        $this->requestVersion = $request?->version;
        $this->orderFingerprint = null;
        if ($this->tab === 'os' && $order?->operational_status === WorkOrderStatus::Planning
            && $this->orderPage($order) === 'visualizar' && Gate::allows('release', $order)) {
            $this->orderFingerprint = $order->fingerprint();
        }
        $this->planId = $order?->current_released_revision_id;
        $this->proposalFingerprint = $this->tab === 'proposta' && $this->subTab === 'visualizar'
            ? $proposal?->draftRevision?->fingerprint() : null;
    }

    private function orderPage(WorkOrder $order): string
    {
        return match ($this->subTab) {
            'informacoes', 'visualizar' => $this->subTab,
            default => $order->operational_status === WorkOrderStatus::Planning && $this->releaseBlocker($order)
                ? 'informacoes' : 'visualizar',
        };
    }

    public function readCommercialNotice(int $id, bool $redeliver = false): void
    {
        $order = $this->records()[2];
        abort_unless($order, 404);
        Gate::authorize('reconcile', $order);
        $difference = $order->executionDiscrepancies()->where('commercial_addition', true)->findOrFail($id);
        $notices = app(CommercialNotices::class);
        if ($redeliver) {
            $notices->deliver($difference->id);

            return;
        }
        $notices->read($difference->id);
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

    public function getHeading(): Htmlable
    {
        [$document, $status, $color] = CaseAccess::stage(...$this->records());

        return view('filament.service-cases.heading', [
            'title' => $this->getTitle(),
            'label' => $document && $this->tab !== 'atendimento' ? $document.' '.($status === 'Rascunho' ? 'em rascunho' : mb_lcfirst($status)) : null,
            'color' => $color,
        ]);
    }

    public function getSubheading(): Htmlable
    {
        return view('filament.service-cases.subheading', ['customer' => $this->record->customer->legal_name]);
    }

    public function editRequestAction(): Action
    {
        return Action::make('editRequest')->label('Editar')->color('gray')->size('sm')->icon('heroicon-o-pencil-square')
            ->extraAttributes(['aria-label' => 'Editar solicitante e local'])
            ->authorize(fn () => $this->tab === 'atendimento' && ! $this->editingRequest
                && ($request = $this->requestForActions()) && CustomerRequestResource::canEditCaseDetails($this->record, $request))
            ->action(function (array $arguments) {
                $this->focusNotes = ($arguments['focusNotes'] ?? false) === true;
                $this->editingRequest = true;
            });
    }

    public function editProposalContact(): void
    {
        abort_unless($this->tab === 'atendimento' && $this->editLinks('atendimento', ...$this->records())['contact'], 403);
        $this->editingRequest = true;
    }

    private function editLinks(string $tab, ?CustomerRequest $request, ?Proposal $proposal, ?WorkOrder $order): array
    {
        $params = ['record' => $proposal, 'aba' => $tab];
        if ($tab === 'atendimento' && $this->returnTo === 'proposta') {
            $params['retorno'] = 'proposta';
        }
        $proposalEdit = match (true) {
            $proposal && Gate::allows('update', $proposal) => ProposalResource::getUrl('edit', $params),
            $proposal && Gate::allows('revise', $proposal) => ProposalResource::getUrl('case-edit', $params),
            default => null,
        };
        $orderEdit = $order && $this->record->allowsChanges() && Gate::allows('update', $order);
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
            'proposal' => $tab === 'proposta' && $this->record->allowsChanges() && $proposalEdit ? $items : null,
            'order' => $orderEdit,
        ];
    }

    public function issueAction(): Action
    {
        $proposal = $this->records()[1];
        if ($this->tab !== 'proposta' || $this->subTab !== 'visualizar' || ! $this->proposalFingerprint
            || ! $this->record->allowsChanges() || ! $proposal?->draftRevision || $this->record->commercial_changes) {
            return Action::make('issue')->hidden();
        }

        return IssueProposalAction::make($proposal, $proposal->draftRevision, $this->proposalFingerprint,
            ServiceCaseResource::getUrl('view', ['record' => $this->record, 'aba' => 'proposta']))
            ->label('Gerar proposta')->modalSubmitActionLabel('Gerar proposta');
    }

    public function applyCommercialAction(): Action
    {
        $order = $this->records()[2];
        if (! $order || $this->tab !== 'os' || ! $this->record->allowsChanges()) {
            return Action::make('applyCommercial')->hidden();
        }

        return $this->commercialAction($order);
    }

    public function startPlanningAction(): Action
    {
        $order = $this->records()[2];
        if (! $order || ! $this->record->allowsChanges()) {
            return Action::make('startPlanning')->hidden();
        }

        return $this->openingAction($order, ServiceCaseResource::orderUrl($this->record, 'informacoes'));
    }

    public function releaseAction(): Action
    {
        $order = $this->records()[2];
        if ($this->tab !== 'os' || ! $this->orderFingerprint || ! $this->record->allowsChanges()
            || $order?->operational_status !== WorkOrderStatus::Planning || $this->orderPage($order) !== 'visualizar') {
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
                $this->redirect(ServiceCaseResource::itemsUrl($this->record, 'recebimento'));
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
                Select::make('internal_assignee_id')->label('Responsável interno')->options(fn () => WorkOrderResource::activeMembers())
                    ->visible(fn () => Gate::allows('assign', WorkOrder::class))->searchable(),
                DatePicker::make('internal_delivery_date')->label('Previsão interna de entrega'),
            ])->modalSubmitActionLabel('Salvar')
            ->action(fn (array $data) => $this->change(fn () => app(EditCase::class)->followUp(auth()->user(), $this->record->id, $this->version, $data))),
            'Descartar alterações?', 'O acompanhamento interno permanecerá como estava.', 'Descartar alterações');
    }

    public function planningAction(): Action
    {
        $o = $this->records()[2];

        return DrawerDiscard::protect(Action::make('planning')->label('Revisar planejamento')->icon('heroicon-o-pencil-square')->color('gray')->size('sm')->slideOver()->modalSubmitActionLabel('Salvar alterações')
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
                Select::make('coordinator_membership_id')->label('Coordenador da OS')->options(fn () => WorkOrderResource::coordinators())->visible(fn () => Gate::allows('assign', WorkOrder::class))->required(),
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

    public function newRevisionAction(): Action
    {
        $proposal = $this->records()[1];

        return Action::make('newRevision')->label('Preparar nova revisão')->icon('heroicon-o-document-plus')
            ->authorize(fn () => $proposal && $this->issuedRevisionId && ! $proposal->draftRevision
                && $proposal->current_revision_id === $this->issuedRevisionId && Gate::allows('revise', $proposal))
            ->modalHeading('Preparar nova revisão?')
            ->modalDescription('A proposta emitida será copiada para um rascunho. O PDF e a resposta da revisão anterior serão preservados.')
            ->schema([Textarea::make('reason')->label('Motivo da revisão')->required()->rows(3)->maxLength(10000)])
            ->modalSubmitActionLabel('Preparar revisão')
            ->action(function (array $data) use ($proposal) {
                if ($this->record->commercial_changes) {
                    $this->change(fn () => app(EditCase::class)->prepare(auth()->user(), $this->record->id, $this->version, true, $data['reason']));

                    return;
                }
                try {
                    app(CreateProposalRevision::class)->execute(auth()->user(), $proposal, $this->issuedRevisionId, $data['reason']);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                Notification::make()->success()->title('Revisão criada em rascunho')->send();
                $this->redirect(ServiceCaseResource::getUrl('view', ['record' => $this->record, 'aba' => 'proposta', 'subaba' => 'informacoes']));
            });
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
        $this->redirect($this->tab === 'os'
            ? ServiceCaseResource::orderUrl($this->record, 'informacoes')
            : ServiceCaseResource::getUrl('view', ['record' => $this->record, 'aba' => $this->tab]));
    }

    protected function getViewData(): array
    {
        $case = $this->record;
        Gate::authorize('view', $case);
        [$request,$proposal,$order] = $this->records();
        $direct = CaseAccess::canStartReceipt($case, $proposal, $order);
        $tabs = CaseNavigation::areas($request, $proposal, $order, $direct);
        if ($this->tab === 'cliente') {
            Gate::authorize('view', $case->customer);
        }
        $active = isset($tabs[$this->tab]) ? $this->tab : array_key_first($tabs);
        $itemSections = CaseNavigation::itemSections($tabs);
        $itemSection = $active === 'recebimento' ? 'recebimento' : (isset($itemSections[$this->subTab]) ? $this->subTab : 'servicos');
        if ($active === 'itens' && $itemSection === 'recebimento') {
            $active = 'recebimento';
        }
        $edit = in_array($active, ['atendimento', 'itens', 'proposta', 'os'], true)
            ? $this->editLinks($active, $request, $proposal, $order) : [];
        $zone = app(TenantContext::class)->tenant()->timezone;
        $issued = $proposal?->currentRevision;
        $showDecision = $active === 'proposta' && $issued && Gate::allows('view', $proposal);
        $showDelivery = $showDecision && Gate::any(['share', 'deliveryHistory'], $proposal);
        if ($showDecision && ($this->subTab === 'resposta' || ($showDelivery && $this->subTab === 'enviar'))) {
            CaseNavigation::register($case, $tabs, $active, $this->subTab, (bool) $edit['proposal'], true, $showDelivery);
            $active = $this->subTab;
            $issued->loadMissing('pdfFile');
            if ($active === 'resposta') {
                $issued->loadMissing('decision.actor.user', 'decision.evidence');
            }

            return compact('case', 'active', 'zone', 'order', 'proposal', 'issued');
        }
        if ($active === 'documentos' && $this->subTab === 'solicitacao') {
            abort_unless($request, 404);
            Gate::authorize('view', $request);
            CustomerRequestResource::loadDetails($request);
            CaseNavigation::register($case, $tabs, $active);
            $active = 'solicitacao';

            return compact('case', 'active', 'zone', 'order', 'request');
        }
        $working = $proposal?->draftRevision ?? $issued;
        $workingData = $working ? CaseImpact::commercial($working, $case->commercial_changes['data'] ?? null) : [];
        $approved = $proposal?->revisions()->where('status', 'approved')->latest('revision_no')->first();
        $released = $order?->releasedRevision;
        $contactName = $locationName = null;
        if ($active === 'atendimento') {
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
        $commercial = $issued && ! $proposal->isCancelled() ? CaseImpact::compare(CaseImpact::commercial($issued), $workingData) : [];
        $applicationPending = $order && ($proposal || $active === 'os') && $this->pendingAcceptance($order);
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
        $showProgress = $active === 'fluxo' || ($active === 'atendimento' && $order);
        $flow = app(CaseFlow::class)->build($case, $tabs, $applicationPending, (bool) $commercial, (bool) $operational, currentOnly: ! $showProgress);
        $showProposalForm = $active === 'proposta' && $edit['proposal'] && match ($this->subTab) {
            'informacoes' => true,
            'visualizar' => false,
            default => ! $issued || $proposal->draftRevision || $case->commercial_changes,
        };
        $orderPage = $active === 'os' && $order && $plan ? $this->orderPage($order) : null;
        CaseNavigation::register($case, $tabs, $active,
            orderPage: $orderPage,
            itemSection: $itemSection,
            proposalPage: $active === 'proposta' && $working ? ($showProposalForm ? 'informacoes' : 'visualizar') : null,
            canEditProposal: ! empty($edit['proposal']),
            showDecision: $showDecision,
            showDelivery: $showDelivery,
        );
        $current = $flow['current'];
        $advance = $case->allowsChanges() ? $this->caseAdvance($flow, $active, $showProposalForm, $orderPage === 'visualizar') : null;
        $advanceDescription = $advance && ! $advance->isDisabled()
            ? $this->advanceDescription($current['advance'], $advance)
            : null;
        if ($active === 'fluxo') {
            return compact('case', 'active', 'zone', 'order', 'flow', 'tabs', 'advance', 'advanceDescription');
        }
        if ($active === 'cliente') {
            $customerDetails = $this->customerDetails(
                $working ? $workingData['customer_contact_id'] : ($request?->customer_contact_id ?? $plan?->customer_contact_id),
                $working ? $workingData['customer_location_id'] : ($request?->customer_location_id ?? $plan?->default_location_id),
            );

            return compact('case', 'active', 'zone', 'order', 'current', 'advance', 'advanceDescription', 'customerDetails');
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
        $terms = $orderPage && $order->source_proposal_id && (! $released || $orderPage === 'informacoes')
            ? ProposalOperationalPlan::appliedTerms($released ?? $plan) : [];
        $sheet = match (true) {
            $active === 'proposta' && $working && ! $showProposalForm => CaseProposalSheet::data($case, $working, $workingData, $lines),
            $active === 'os' && $order && $plan => CaseWorkOrderSheet::data($case, $order, $released ?? $plan, $terms['reviewer_name'] ?? null),
            default => null,
        };
        if ($active === 'documentos') {
            $request?->loadMissing('files');
        }
        $certificates = collect();
        if ($active === 'documentos' || $active === 'historico') {
            $proposal?->load('revisions.creator.user', 'revisions.decision.actor.user', 'revisions.formalizer.user');
            $order?->load(['revisions' => fn ($query) => $query->when(! $canPlan, fn ($q) => $q->whereIn('status', ['released', 'superseded']))->with('document.file', 'creator.user', 'releaser.user')]);
            if ($order && Gate::allows('viewAny', Certificate::class)) {
                $certificates = Certificate::whereHas('item', fn ($q) => $q->where('work_order_id', $order->id))->with('number')->get();
            }
        }

        return compact('case', 'itemSection', 'orderPage', 'terms', 'flow', 'current', 'advance', 'advanceDescription', 'showProposalForm', 'edit', 'contactName', 'locationName', 'sheet', 'applicationPending', 'request', 'proposal', 'order', 'direct', 'zone', 'active', 'working', 'issued', 'released', 'approved', 'commercial', 'operational', 'plan', 'lines', 'workingData', 'planning', 'certificates');
    }
}
