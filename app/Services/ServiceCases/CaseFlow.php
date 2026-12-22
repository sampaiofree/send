<?php

namespace App\Services\ServiceCases;

use App\Actions\ServiceCases\CloseCase;
use App\Enums\CustomerRequestStatus;
use App\Enums\ServiceCaseStatus;
use App\Enums\WorkOrderStatus;
use App\Models\ActivityLog;
use App\Models\Proposal;
use App\Models\ServiceCase;
use App\Models\WorkOrder;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Gate;

/** Read-only milestones. The existing actions remain responsible for every transition. */
final readonly class CaseFlow
{
    public function __construct(private CaseFlowProgress $progress) {}

    public function build(ServiceCase $case, array $tabs, bool $applicationPending, bool $commercial, bool $operational): array
    {
        Gate::authorize('view', $case);
        $access = new CaseAccess(auth()->user());
        [$request, $proposal, $order] = $access->records($case);
        $status = $order?->operational_status;
        $cancelled = $status === WorkOrderStatus::Cancelled;
        $active = $case->isOpen() && ! $cancelled;
        $plan = $order?->releasedRevision ?? ($access->drafts ? $order?->draftRevision : null);
        $lines = $plan?->items ?? $proposal?->currentRevision?->items ?? $proposal?->draftRevision?->items ?? $request?->items ?? collect();
        $equipment = isset($tabs['recebimento']) ? $this->progress->equipment($order ?? $request, $lines) : null;
        $returns = $equipment ? $equipment['received'] - $equipment['returned'] : 0;
        $execution = $order?->releasedRevision ? $this->progress->execution($order) : null;
        $certificates = $execution['certificates'] ?? null;
        $documents = $certificates ? $certificates['total'] - $certificates['published'] : 0;
        $pending = $history = [];
        $state = $proposal?->currentRevision?->displayStatus();
        $canComplete = $status === WorkOrderStatus::Completed && Gate::allows('complete', $case)
            && ! CloseCase::blocker($case, ServiceCaseStatus::Completed);
        $current = $this->step('Atendimento aberto', $case->created_at, 'atendimento');

        if ($request && $request->status !== CustomerRequestStatus::Linked) {
            $sent = $this->event($case, 'customer_request', $request->id, 'customer_request.submitted');
            if ($sent && $request->status !== CustomerRequestStatus::AwaitingProposal) {
                $history[] = $this->step('Encaminhado ao comercial', $sent);
            }
            $current = match ($request->status) {
                CustomerRequestStatus::Draft => $this->step('Solicitação em rascunho', $request->created_at, 'atendimento'),
                CustomerRequestStatus::AwaitingProposal => $this->step('Aguardando proposta', $sent, isset($tabs['proposta']) ? 'proposta' : 'atendimento'),
                CustomerRequestStatus::Converted => $this->step('Solicitação convertida', null, 'atendimento'),
                CustomerRequestStatus::Cancelled => $this->step('Solicitação cancelada', null, 'atendimento', tone: 'danger'),
                default => $current,
            };
        }

        if ($equipment && $equipment['received']) {
            $history[] = $this->step('Recebimento iniciado', $equipment['firstReceipt']);
            if (! $returns) {
                $history[] = $this->step('Equipamentos devolvidos', $equipment['lastReturn']);
            }
        }

        if ($proposal) {
            $history = array_merge($history, $this->commercialHistory($proposal));
            $issued = $proposal->currentRevision;
            $draft = $proposal->draftRevision;
            if ($active && ($draft || $commercial)) {
                $pending['proposta'] = $draft ? 'Finalizar a proposta · Rev. '.$draft->displayNumber() : 'Preparar a revisão da proposta';
            }
            if ($state === 'awaiting_approval') {
                $current = $this->step('Aguardando aprovação do cliente', $issued->formalized_at, 'proposta', 'Rev. '.$issued->displayNumber().' · Válida até '.$issued->valid_until->format('d/m/Y'));
                if ($order && $active) {
                    $pending['decisao'] = 'Aguardar decisão do cliente sobre a revisão '.$issued->displayNumber();
                }
            } elseif ($draft) {
                $current = $this->step($draft->revision_no ? 'Revisão da proposta em elaboração' : 'Proposta em elaboração', $draft->created_at, 'proposta', 'Rev. '.$draft->displayNumber(), $draft->creator?->user?->name);
            } elseif ($state === 'rejected' || $state === 'expired') {
                $current = $this->step('Avaliar nova proposta', $state === 'rejected' ? $issued->decision?->created_at : null, 'proposta', tone: 'warning');
            } elseif ($state === 'approved' && ! $order) {
                $current = $this->step('Aceite registrado', $issued->decision?->created_at, 'proposta');
            }
        }

        if ($order) {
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
            $current = $this->orderStage($case, $order, $execution, $returns, $documents, $canComplete);
        }

        if ($case->isOpen() && $returns) {
            $pending['recebimento'] = 'Equipamentos a devolver · '.$returns;
        }
        if (! $case->isOpen()) {
            $complete = $case->status === ServiceCaseStatus::Completed;
            $current = $this->step($complete ? 'Atendimento concluído' : 'Atendimento cancelado', $case->closed_at, 'historico', actor: $case->closedBy?->user?->name, tone: $complete ? 'done' : 'danger');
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
                $future[] = 'Liberação da OS';
            }
            if ((! $order && $access->orders) || $status === WorkOrderStatus::Draft || ($status === WorkOrderStatus::Open && ! $execution['finished'])) {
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
            if ($status !== WorkOrderStatus::Completed) {
                $future[] = 'Conclusão do atendimento';
            }
        }

        // Sort by registration for backdated decisions. Derived milestones have no invented timestamp.
        $steps = collect($history)->sortBy(fn ($step) => ($step['recorded'] ?? $step['at'])?->format('U.u') ?? PHP_INT_MAX)->values();
        if ($execution && $execution['finished'] && ! $cancelled) {
            $steps->push($this->step($execution['fulfilled'] ? 'Serviços concluídos' : 'Saldo com destinação registrada'));
        }
        if ($status === WorkOrderStatus::Completed) {
            $steps->push($this->step('OS concluída', $order->completed_at, actor: $order->completedBy?->user?->name));
        }
        $earlier = $steps->count() > 10 ? $steps->splice(0, $steps->count() - 6) : collect();
        $steps->prepend($this->step('Atendimento iniciado', $case->created_at, actor: $case->owner->user->name));
        $steps->push($current + ['current' => true]);
        foreach ($future as $title) {
            $steps->push($this->step($title, tone: 'future'));
        }

        return compact('steps', 'earlier', 'canComplete', 'current', 'pending', 'execution', 'equipment', 'certificates');
    }

    private function commercialHistory(Proposal $proposal): array
    {
        $history = [];
        $revisions = $proposal->revisions()->with('creator.user', 'decision.actor.user', 'formalizer.user')->orderBy('revision_no')->get();
        foreach ($revisions as $revision) {
            $detail = 'Rev. '.$revision->displayNumber();
            if ($revision->status === 'draft') {
                continue;
            }
            $history[] = $this->step($revision->revision_no ? 'Revisão da proposta' : 'Elaboração da proposta', $revision->created_at, detail: $detail, actor: $revision->creator?->user?->name);
            $history[] = $this->step('Proposta emitida', $revision->formalized_at, detail: $detail, actor: $revision->formalizer?->user?->name);
            if ($decision = $revision->decision) {
                $approved = $decision->decision === 'approved';
                $history[] = $this->step($approved ? 'Proposta aprovada' : 'Proposta recusada', $decision->decided_at, detail: $detail, actor: $decision->actor?->user?->name, tone: $approved ? 'done' : 'danger') + ['recorded' => $decision->created_at];
            } elseif ($revision->displayStatus() === 'expired' && $revision->id === $proposal->current_revision_id) {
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
        if ($order->operational_status === WorkOrderStatus::Cancelled) {
            $history[] = $this->step('OS cancelada', $order->cancelled_at, tone: 'danger');
        }

        return $history;
    }

    private function orderStage(ServiceCase $case, WorkOrder $order, ?array $execution, int $returns, int $documents, bool $canComplete): array
    {
        $status = $order->operational_status;
        if ($status === WorkOrderStatus::Completed) {
            return $this->step($canComplete ? 'Pronto para concluir atendimento' : 'Encerramento do atendimento', $order->completed_at, 'atendimento');
        }
        if ($status === WorkOrderStatus::Cancelled) {
            return $returns ? $this->step('Aguardando devolução', null, 'recebimento')
                : $this->step('Atendimento aberto com OS cancelada', $order->cancelled_at, 'atendimento', tone: 'warning');
        }
        if ($status === WorkOrderStatus::Draft) {
            return $this->step('Aguardando liberação da OS', $order->created_at, 'os');
        }
        if (! $execution['finished']) {
            return $status === WorkOrderStatus::Open
                ? $this->step('Aguardando execução', $order->opened_at, 'execucao')
                : $this->step('Em execução', $this->event($case, 'work_order', $order->id, 'work_order.execution_started'), 'execucao', actor: $order->coordinator?->user?->name);
        }

        return match (true) {
            $documents > 0 => $this->step('Documentação pendente', null, 'certificados'),
            $returns > 0 => $this->step('Aguardando devolução', null, 'recebimento'),
            ! $execution['ready'] => $this->step('Verificar pendências da OS', null, 'execucao', tone: 'warning'),
            default => $this->step('Aguardando conclusão da OS', null, 'execucao'),
        };
    }

    private function event(ServiceCase $case, string $type, int $id, string $action): ?CarbonInterface
    {
        return ActivityLog::query()->where('tenant_id', $case->tenant_id)->where('customer_id', $case->customer_id)
            ->where('subject_type', $type)->where('subject_id', $id)->where('action', $action)->oldest('id')->first(['occurred_at'])?->occurred_at;
    }

    private function step(string $title, ?CarbonInterface $at = null, ?string $tab = null, ?string $detail = null, ?string $actor = null, ?string $tone = null): array
    {
        $tone ??= $tab ? 'current' : 'done';

        return compact('title', 'at', 'tab', 'detail', 'actor', 'tone');
    }
}
