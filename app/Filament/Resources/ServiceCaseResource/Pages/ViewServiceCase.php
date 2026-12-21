<?php

namespace App\Filament\Resources\ServiceCaseResource\Pages;

use App\Actions\ServiceCases\EditCase;
use App\Actions\ServiceCases\StartCaseReceipt;
use App\Actions\WorkOrders\GenerateOrderPdf;
use App\Enums\PermissionKey;
use App\Filament\Resources\AssetCustodyEventResource\ReceiveEquipment;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\RendersPermissionSnapshot;
use App\Models\Certificate;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\WorkOrder;
use App\Services\ServiceCases\CaseAccess;
use App\Services\ServiceCases\CaseImpact;
use App\Services\Tenancy\TenantContext;
use App\Services\WorkOrders\ProposalOperationalPlan;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class ViewServiceCase extends ViewRecord
{
    use RendersPermissionSnapshot;

    protected static string $resource = ServiceCaseResource::class;

    protected string $view = 'filament.service-cases.view';

    #[Url(as: 'aba')]
    public string $tab = 'atendimento';

    #[Locked]
    public int $version;

    #[Locked]
    public ?int $planId = null;

    protected function fillForm(): void
    {
        $this->version = $this->record->version;
        $this->planId = $this->records()[2]?->current_released_revision_id;
    }

    private function records(): array
    {
        $access = new CaseAccess(auth()->user());
        $this->record->loadMissing($access->relations());

        return $access->records($this->record);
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
        [$r,$p,$o] = $this->records();
        $state = $o
            ? ($o->releasedRevision ? 'OS rev. '.$o->releasedRevision->displayNumber() : 'OS').' · '.$o->operational_status->getLabel()
            : ($p?->currentRevision?->statusLabel() ?? $p?->draftRevision?->statusLabel() ?? $r?->status->getLabel());

        return implode(' · ', [$state, $this->record->customer->legal_name, $this->record->created_at->timezone(app(TenantContext::class)->tenant()->timezone)->format('d/m/Y'), $this->record->owner->user->name]);
    }

    protected function getHeaderActions(): array
    {
        [$request,$proposal,$order] = $this->records();
        $actions = [];
        if ($proposal) {
            $actions[] = Action::make('proposal')->label('Ver proposta')->color('gray')->url(ProposalResource::getUrl('view', ['record' => $proposal, 'revision' => $proposal->current_revision_id]));
        }
        if ($order) {
            $actions[] = Action::make('order')->label($order->current_released_revision_id ? 'Ver OS' : 'Ver OS em rascunho')->color('gray')->url(WorkOrderResource::getUrl('view', ['record' => $order]));
        }
        if ($request && Gate::allows('convert', $request)) {
            $actions[] = Action::make('convert')->label('Preparar proposta')->url(ProposalResource::getUrl('create', ['source_request' => $request->id]));
        }
        $edit = match (true) {
            $proposal && Gate::allows('update', $proposal) => ProposalResource::getUrl('edit', ['record' => $proposal]),
            $proposal && Gate::allows('revise', $proposal) => ProposalResource::getUrl('case-edit', ['record' => $proposal]),
            $request && CustomerRequestResource::canEdit($request) => CustomerRequestResource::getUrl('edit', ['record' => $request]),
            $order && Gate::allows('update', $order) => WorkOrderResource::getUrl('edit', ['record' => $order]),
            default => null,
        };
        if ($edit) {
            $actions[] = Action::make('editCase')->label('Editar atendimento')->icon('heroicon-o-pencil-square')->url($edit);
        }

        return $actions;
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

    public function receiveAction(): Action
    {
        return ReceiveEquipment::make($this->records()[0]);
    }

    public function planningAction(): Action
    {
        $o = $this->records()[2];

        return DrawerDiscard::protect(Action::make('planning')->label('Editar planejamento')->slideOver()->modalSubmitActionLabel('Salvar alterações')
            ->authorize(fn () => $o && Gate::allows('revise', $o) && ! $o->draftRevision)
            ->fillForm(fn () => $this->record->planning_changes['data'] ?? CaseImpact::planning($o->releasedRevision))
            ->schema([
                Select::make('coordinator_membership_id')->label('Responsável')->options(fn () => WorkOrderResource::coordinators())->visible(fn () => Gate::allows('assign', WorkOrder::class))->required(),
                DatePicker::make('expected_start_date')->label('Previsão de início'),
                DatePicker::make('expected_delivery_date')->label('Previsão de entrega'),
                Textarea::make('notes')->label('Observação interna do laboratório')->helperText('Integra o planejamento da OS.'),
            ])->action(fn (array $data) => $this->change(fn () => app(EditCase::class)->planning(auth()->user(), $this->record->id, $this->version, $this->planId, $data))),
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
        $this->redirect(ServiceCaseResource::getUrl('view', ['record' => $this->record]));
    }

    protected function getViewData(): array
    {
        $case = $this->record;
        Gate::authorize('view', $case);
        [$request,$proposal,$order] = $this->records();
        $direct = $proposal && ! $order && ! $case->customer_request_id && Gate::allows('create', CustomerRequest::class) && Gate::allows(PermissionKey::CustodyRecord->value) && Proposal::whereKey($proposal->id)->pendingFirstAcceptance()->exists();
        $tabs = CaseAccess::tabs($request, $order, $direct);
        $active = isset($tabs[$this->tab]) ? $this->tab : 'atendimento';
        $zone = app(TenantContext::class)->tenant()->timezone;
        $issued = $proposal?->currentRevision;
        $working = $proposal?->draftRevision ?? $issued;
        $workingData = $working ? ($case->commercial_changes['data'] ?? CaseImpact::commercial($working)) : [];
        $approved = $proposal?->revisions()->where('status', 'approved')->latest('revision_no')->first();
        $released = $order?->releasedRevision;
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
        $lines = $workingData['items'] ?? $plan?->items->toArray() ?? $request?->items->toArray() ?? [];
        if ($proposal) {
            $frozen = collect($issued?->snapshot['items'] ?? [])->keyBy('line_no');
            foreach ($lines as $i => $line) {
                $original = $frozen->get($line['line_no'] ?? null);
                if ($original && $original['asset_id'] === $line['asset_id'] && $original['service_id'] === $line['service_id']) {
                    $lines[$i]['service_snapshot'] = $original;
                }
            }
        }
        $events = collect();
        $certificates = collect();
        if ($active === 'recebimento' && ($order || $request)) {
            $events = ($order ?? $request)->custodyEvents()->with(['asset', 'recordedBy.user'])->latest('occurred_at')->get();
        }
        if ($active === 'documentos' || $active === 'historico') {
            $proposal?->load('revisions.creator.user', 'revisions.decision.actor.user', 'revisions.formalizer.user');
            $order?->load(['revisions' => fn ($query) => $query->when(! $canPlan, fn ($q) => $q->whereIn('status', ['released', 'superseded']))->with('document.file', 'creator.user', 'releaser.user')]);
            if ($order && Gate::allows('viewAny', Certificate::class)) {
                $certificates = Certificate::whereHas('item', fn ($q) => $q->where('work_order_id', $order->id))->with('number')->get();
            }
        }

        return compact('case', 'applicationPending', 'request', 'proposal', 'order', 'direct', 'zone', 'tabs', 'active', 'working', 'issued', 'released', 'approved', 'commercial', 'operational', 'plan', 'lines', 'workingData', 'planning', 'events', 'certificates');
    }
}
