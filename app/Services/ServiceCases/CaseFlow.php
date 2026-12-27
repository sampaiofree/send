<?php

namespace App\Services\ServiceCases;

use App\Enums\AssetCustodyEventType;
use App\Enums\CaseAdvance;
use App\Enums\CustomerRequestStatus;
use App\Enums\WorkOrderStatus;
use App\Models\ActivityLog;
use App\Models\Proposal;
use App\Models\ProposalCommunication;
use App\Models\ServiceCase;
use App\Models\WorkOrder;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Gate;

/** Read-only milestones. The existing actions remain responsible for every transition. */
final readonly class CaseFlow
{
    public function __construct(private CaseFlowProgress $progress) {}

    public function build(ServiceCase $case, array $tabs, bool $applicationPending = false, bool $commercial = false, bool $operational = false, bool $currentOnly = false): array
    {
        Gate::authorize('view', $case);
        $access = new CaseAccess(auth()->user());
        [$request, $proposal, $order] = $access->records($case);
        $status = $order?->operational_status;
        $cancelled = $status === WorkOrderStatus::Cancelled;
        $cancelledProposal = $proposal?->isCancelled() && ! $order;
        $active = $case->allowsChanges() && ! $cancelled && ! $cancelledProposal && $request?->status !== CustomerRequestStatus::Cancelled;
        $equipment = null;
        if (! $currentOnly && isset($tabs['recebimento']) && ($order || ($request && Gate::allows('recordCustody', $request)))) {
            $plan = $order?->releasedRevision ?? ($access->drafts ? $order?->draftRevision : null);
            $lines = $plan?->items ?? $proposal?->draftRevision?->items ?? $proposal?->currentRevision?->items;
            if (! $lines && $request && $case->proposal_id && ! $order) {
                $lines = CaseAccess::receiptRevision($case, $request)?->items()
                    ->get(['id', 'service_id', 'asset_id', 'asset_type_id', 'quantity', 'planned_mode']);
            }
            $lines ??= $request?->items ?? collect();
            $equipment = $this->progress->equipment($order ?? $request, $lines);
        }
        $returns = $equipment ? $equipment['received'] - $equipment['returned'] : 0;
        $needsExecution = ! $currentOnly || ($active && in_array($status, [WorkOrderStatus::Open, WorkOrderStatus::InProgress], true));
        $execution = $needsExecution && $order?->releasedRevision ? $this->progress->execution($order) : null;
        // The heading only needs to know whether a return is pending, never the movement history.
        if ($currentOnly && $order && $case->allowsChanges() && isset($tabs['recebimento']) && ($cancelled || ($execution['finished'] ?? false))) {
            Gate::authorize('view', $order);
            $returns = (int) $order->custodyEvents()->latestPerAssetAndOrder()->where('event_type', '!=', AssetCustodyEventType::Returned)->exists();
        }
        if ($currentOnly && $cancelledProposal && $request && isset($tabs['recebimento']) && Gate::allows('recordCustody', $request)) {
            $returns = (int) $request->custodyEvents()->latestPerAssetAndOrder()->where('event_type', '!=', AssetCustodyEventType::Returned)->exists();
        }
        $certificates = $execution['certificates'] ?? null;
        $documents = $certificates ? $certificates['total'] - $certificates['published'] : 0;
        $pending = $history = [];
        $state = $proposal?->currentRevision?->displayStatus();
        $current = $this->step(CaseAccess::stageLabel($request, $proposal, $order), $case->created_at, 'atendimento');

        if ($request) {
            $sent = $currentOnly ? null : $this->event($case, 'customer_request', $request->id, 'customer_request.submitted');
            $requestStatus = $request->status->forCase();
            $awaitingProposal = $access->commercial && ! $proposal && ! $order;
            if (! $currentOnly && $requestStatus === CustomerRequestStatus::Completed
                && ($awaitingProposal || ($sent && ($proposal || $order)))) {
                $history[] = $this->step('Solicitação concluída', $sent, detail: $sent ? 'Encaminhada ao comercial' : null);
            }
            $current = match ($requestStatus) {
                CustomerRequestStatus::Draft => $this->step('Solicitação em rascunho', $request->created_at, 'atendimento', advance: CaseAdvance::SubmitRequest),
                CustomerRequestStatus::Cancelled => $this->step('Solicitação cancelada', $request->updated_at, 'atendimento', tone: 'danger'),
                default => ! $awaitingProposal
                    ? $this->step('Solicitação concluída', $sent, 'atendimento', tone: 'done')
                    : $this->step('Aguardando proposta', $sent, isset($tabs['proposta']) ? 'proposta' : 'atendimento', advance: CaseAdvance::StartProposal),
            };
        }

        if ($equipment && $equipment['received']) {
            $history[] = $this->step('Recebimento iniciado', $equipment['firstReceipt']);
            if (! $returns) {
                $history[] = $this->step('Equipamentos devolvidos', $equipment['lastReturn']);
            }
        }

        if ($proposal && (! $currentOnly || ! $order)) {
            if (! $currentOnly) {
                $history = array_merge($history, $this->commercialHistory($proposal));
            }
            $issued = $proposal->currentRevision;
            $draft = $proposal->draftRevision;
            if ($active && ($draft || $commercial)) {
                $pending['proposta'] = $draft ? 'Finalizar a proposta · Rev. '.$draft->displayNumber() : 'Preparar a revisão da proposta';
            }
            if ($cancelledProposal) {
                $current = $this->step('Proposta cancelada', $proposal->cancelled_at, 'proposta',
                    actor: $proposal->cancelledBy?->user?->name, tone: 'danger');
                if ($returns) {
                    $history[] = $current;
                    $current = $this->step('Aguardando devolução', null, 'recebimento', advance: CaseAdvance::Returns);
                }
            } elseif (! $order && ! $draft && $case->commercial_changes) {
                $current = $this->step('Alterações comerciais pendentes', $case->updated_at, 'proposta', advance: CaseAdvance::ReviseProposal);
            } elseif ($state === 'awaiting_approval' && (! $draft || $order)) {
                $send = $active && Gate::allows('share', $proposal)
                    && (! Gate::allows('recordDecision', $proposal) || ! ProposalCommunication::whereProposalId($proposal->id)->whereRevisionId($issued->id)->exists());
                $current = $this->step('Aguardando aprovação do cliente', $issued->formalized_at, 'proposta', 'Rev. '.$issued->displayNumber().' · Válida até '.$issued->valid_until->format('d/m/Y'), advance: $send ? CaseAdvance::SendProposal : CaseAdvance::RecordDecision);
                if ($order && $active) {
                    $pending['decisao'] = 'Aguardar decisão do cliente sobre a revisão '.$issued->displayNumber();
                }
            } elseif ($draft) {
                $current = $this->step($draft->revision_no ? 'Revisão da proposta em elaboração' : 'Proposta em elaboração', $draft->created_at, 'proposta', 'Rev. '.$draft->displayNumber(), $draft->creator?->user?->name, advance: CaseAdvance::IssueProposal);
            } elseif ($state === 'rejected' || $state === 'expired') {
                $current = $this->step('Avaliar nova proposta', $state === 'rejected' ? $issued->decision?->created_at : null, 'proposta', tone: 'warning', advance: CaseAdvance::ReviseProposal);
            } elseif ($state === 'approved' && ! $order) {
                $current = $this->step('Aceite registrado', $issued->decision?->created_at, 'proposta');
            }
        }

        if ($order && ! $currentOnly) {
            $history = array_merge($history, $this->operationalHistory($case, $order, $access->planning, $execution));
            if ($active && $access->planning && ($applicationPending || $operational || $order->draftRevision?->revision_no)) {
                $pending['os'] = match (true) {
                    $applicationPending => 'Aplicar o aceite ao planejamento da OS',
                    (bool) $order->draftRevision?->revision_no => 'Revisão da OS em elaboração · Rev. '.$order->draftRevision->displayNumber(),
                    default => 'Conferir a revisão da OS',
                };
            }
            if ($active && $execution && ! $execution['finished'] && $status === WorkOrderStatus::InProgress) {
                $pending['execucao'] = $execution['open'] ? 'Finalizar itens em aberto · '.$execution['open'] : 'Conferir o saldo de serviços do plano';
            }
            if ($active && $documents && $status !== WorkOrderStatus::Completed) {
                $pending['certificados'] = 'Verificar documentos pendentes · '.$documents;
            }
            if ($active && Gate::allows('reconcile', $order)) {
                $differences = $order->executionDiscrepancies()->where('status', '!=', 'resolved')->count();
                if ($differences) {
                    $pending['divergencias'] = 'Avaliar divergências · '.$differences;
                }
            }
        }

        if ($order) {
            if ($cancelled && $returns && ! $currentOnly) {
                $history[] = $this->step('OS cancelada', $order->cancelled_at, tone: 'danger');
            }
            $current = $this->orderStage($case, $order, $execution, $returns, $documents);
        }
        if ($case->allowsChanges() && $returns) {
            $pending['recebimento'] = 'Equipamentos a devolver · '.$returns;
        }
        if ($currentOnly) {
            return compact('current');
        }

        $future = [];
        $awaitingNewOffer = ! $order && ! $proposal?->draftRevision && in_array($state, ['rejected', 'expired'], true);
        if ($active && ! $awaitingNewOffer) {
            if (! $order && isset($tabs['proposta'])) {
                if (! $proposal) {
                    $future[] = 'Elaboração da proposta';
                }
                if (! $proposal?->currentRevision || $proposal->draftRevision) {
                    $future[] = 'Emissão da proposta';
                    $future[] = 'Decisão do cliente';
                }
            }
            if (! $order && $access->drafts) {
                $future[] = 'Geração da OS';
                $future[] = 'Abertura da OS';
            }
            if ((! $order && $access->drafts) || $status?->isBeforeRelease()) {
                $future[] = 'Liberação da OS';
            }
            if ((! $order && $access->orders) || $status?->isBeforeRelease() || ($status === WorkOrderStatus::Open && ! $execution['finished'])) {
                $future[] = 'Execução dos serviços';
            }
            if ($access->orders && ! ($execution['finished'] ?? false)) {
                $future[] = 'Finalização dos serviços';
            }
            if ($returns && $current['tab'] !== 'recebimento') {
                $future[] = 'Devolução dos equipamentos';
            }
            if ($access->orders && $status !== WorkOrderStatus::Completed && ! ($execution['ready'] ?? false)) {
                $future[] = 'Conclusão da OS';
            }
        }

        // Sort by registration for backdated decisions. Derived milestones have no invented timestamp.
        $steps = collect($history)->sortBy(fn ($step) => ($step['recorded'] ?? $step['at'])?->format('U.u') ?? PHP_INT_MAX)->values();
        if ($execution && $execution['finished'] && ! $cancelled) {
            $steps->push($this->step($execution['fulfilled'] ? 'Serviços concluídos' : 'Saldo com destinação registrada'));
        }
        $earlier = $steps->count() > 10 ? $steps->splice(0, $steps->count() - 6) : collect();
        $steps->prepend($this->step('Atendimento iniciado', $case->created_at, actor: $case->owner->user->name));
        $currentIndex = $steps->count();
        $steps->push($current + ['current' => true]);
        foreach ($future as $title) {
            $steps->push($this->step($title, tone: 'future'));
        }

        $previewStart = max(0, min($currentIndex - 1, $steps->count() - 3));

        return compact('steps', 'earlier', 'current', 'previewStart', 'pending', 'execution', 'equipment', 'certificates');
    }

    private function commercialHistory(Proposal $proposal): array
    {
        $history = [];
        $cancelledOn = $proposal->cancelled_at?->setTimezone(app(TenantContext::class)->tenant()->timezone)->toDateString();
        $revisions = $proposal->revisions()->with('creator.user', 'decision.actor.user', 'formalizer.user')->orderBy('revision_no')->get();
        foreach ($revisions as $revision) {
            $detail = 'Rev. '.$revision->displayNumber();
            if ($revision->status === 'draft') {
                if ($proposal->isCancelled()) {
                    $history[] = $this->step('Rascunho da proposta', $revision->created_at, detail: $detail, actor: $revision->creator?->user?->name);
                }

                continue;
            }
            $history[] = $this->step($revision->revision_no ? 'Revisão da proposta' : 'Elaboração da proposta', $revision->created_at, detail: $detail, actor: $revision->creator?->user?->name);
            $history[] = $this->step('Proposta emitida', $revision->formalized_at, detail: $detail, actor: $revision->formalizer?->user?->name);
            if ($decision = $revision->decision) {
                $approved = $decision->decision === 'approved';
                $history[] = $this->step($approved ? 'Proposta aprovada' : 'Proposta recusada', $decision->decided_at, detail: $detail, actor: $decision->actor?->user?->name, tone: $approved ? 'done' : 'danger') + ['recorded' => $decision->created_at];
            } elseif ($revision->displayStatus() === 'expired' && $revision->id === $proposal->current_revision_id
                && (! $cancelledOn || $revision->valid_until->toDateString() < $cancelledOn)) {
                $history[] = $this->step('Proposta vencida', null, detail: $detail.' · Validade '.$revision->valid_until->format('d/m/Y'), tone: 'warning');
            }
        }

        return $history;
    }

    private function operationalHistory(ServiceCase $case, WorkOrder $order, bool $planning, ?array $execution): array
    {
        $revisions = $order->revisions()->when(! $planning, fn ($query) => $query->whereIn('status', ['released', 'superseded']))
            ->with('creator.user', 'releaser.user')->orderBy('revision_no')->get();
        $history = [$this->step('OS gerada', $order->created_at, actor: $revisions->first()?->creator?->user?->name)];
        if ($order->planning_started_at) {
            $history[] = $this->step('OS aberta', $order->planning_started_at, actor: $order->planningStartedBy?->user?->name);
        }
        foreach ($revisions as $revision) {
            $detail = 'Rev. '.$revision->displayNumber();
            if ($revision->released_at) {
                $history[] = $this->step($revision->revision_no ? 'Revisão da OS liberada' : 'OS liberada', $revision->released_at, detail: $detail, actor: $revision->releaser?->user?->name);
            } elseif ($revision->abandoned_at) {
                $history[] = $this->step('Revisão da OS abandonada', $revision->abandoned_at, detail: $detail, tone: 'warning');
            }
        }
        if ($execution && ($execution['finished'] || in_array($order->operational_status, [WorkOrderStatus::Cancelled, WorkOrderStatus::Completed], true))) {
            if ($started = $this->event($case, 'work_order', $order->id, 'work_order.execution_started')) {
                $history[] = $this->step('Execução iniciada', $started);
            }
        }

        return $history;
    }

    private function orderStage(ServiceCase $case, WorkOrder $order, ?array $execution, int $returns, int $documents): array
    {
        $status = $order->operational_status;
        if ($status === WorkOrderStatus::Completed) {
            return $this->step('OS concluída', $order->completed_at, 'os', actor: $order->completedBy?->user?->name, tone: 'done');
        }
        if ($status === WorkOrderStatus::Cancelled) {
            return $returns ? $this->step('Aguardando devolução', null, 'recebimento', advance: CaseAdvance::Returns)
                : $this->step('OS cancelada', $order->cancelled_at, 'os', tone: 'danger');
        }
        if ($status === WorkOrderStatus::AwaitingOpening) {
            return $this->step('Aguardando abertura da OS', $order->created_at, 'os', advance: CaseAdvance::OpenOrder);
        }
        if ($status === WorkOrderStatus::Planning) {
            return $this->step('OS em planejamento', $order->planning_started_at ?? $order->created_at, 'os', advance: CaseAdvance::ReleaseOrder);
        }
        if (! $execution['finished']) {
            return $status === WorkOrderStatus::Open
                ? $this->step('Aguardando execução', $order->opened_at, 'execucao', advance: CaseAdvance::StartExecution)
                : $this->step('Em execução', $this->event($case, 'work_order', $order->id, 'work_order.execution_started'), 'execucao', actor: $order->coordinator?->user?->name, advance: CaseAdvance::ContinueExecution);
        }

        return match (true) {
            $documents > 0 => $this->step('Documentação pendente', null, 'certificados', advance: CaseAdvance::Certificates),
            $returns > 0 => $this->step('Aguardando devolução', null, 'recebimento', advance: CaseAdvance::Returns),
            ! $execution['ready'] => $this->step('Verificar pendências da OS', null, 'execucao', tone: 'warning', advance: CaseAdvance::CheckClosure),
            default => $this->step('Aguardando conclusão da OS', null, 'execucao', advance: CaseAdvance::CloseOrder),
        };
    }

    private function event(ServiceCase $case, string $type, int $id, string $action): ?CarbonInterface
    {
        return ActivityLog::query()->where('tenant_id', $case->tenant_id)->where('customer_id', $case->customer_id)
            ->where('subject_type', $type)->where('subject_id', $id)->where('action', $action)->oldest('id')->first(['occurred_at'])?->occurred_at;
    }

    private function step(string $title, ?CarbonInterface $at = null, ?string $tab = null, ?string $detail = null, ?string $actor = null, ?string $tone = null, ?CaseAdvance $advance = null): array
    {
        $tone ??= $tab ? 'current' : 'done';

        return compact('title', 'at', 'tab', 'detail', 'actor', 'tone', 'advance');
    }
}
