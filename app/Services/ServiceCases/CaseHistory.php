<?php

namespace App\Services\ServiceCases;

use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\ServiceCase;
use App\Models\WorkOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CaseHistory
{
    /** Project only known events. Never send raw audit data, destinations or credentials. */
    public static function events(ServiceCase $case, ?CustomerRequest $request, ?Proposal $proposal, ?WorkOrder $order): Collection
    {
        Gate::authorize('view', $case);
        $subjects = [];
        $labels = [];
        $changes = [
            'service_case.completed' => 'Atendimento concluído', 'service_case.cancelled' => 'Atendimento cancelado',
            'service_case.equipment_identified' => 'Equipamento identificado no atendimento',
            'service_case.equipment_removed' => 'Equipamento removido do atendimento',
        ];
        if ($request) {
            Gate::authorize('view', $request);
            $subjects['customer_request'] = [$request->id];
            $labels['customer_request.items_reordered'] = 'Serviços da solicitação reordenados';
            $labels += ['customer_request.updated' => 'Pedido atualizado', 'customer_request.submitted' => 'Encaminhado ao comercial', 'customer_request.cancelled' => 'Pedido cancelado', 'customer_request.attached' => 'Anexo registrado', 'customer_request.linked' => 'Recebimento iniciado'];
        }
        if ($proposal) {
            Gate::authorize('view', $proposal);
            $subjects['proposal'] = [$proposal->id];
            $labels['proposal.cancelled'] = 'Proposta cancelada';
            $labels['proposal.items_reordered'] = 'Serviços da proposta reordenados';
            $labels += ['proposal.draft_updated' => 'Rascunho da proposta atualizado'];
            $changes += ['service_case.commercial' => 'Condições da proposta atualizadas'];
        }
        if ($order) {
            Gate::authorize('view', $order);
            $subjects['work_order'] = [$order->id];
            $subjects['work_order_revision'] = $order->revisions->modelKeys();
            $subjects['service_execution'] = $order->executions()->pluck('id')->all();
            $subjects['service_execution_item'] = $order->executionItems()->pluck('id')->all();
            $labels += ['work_order.planning_started' => 'OS aberta para planejamento', 'work_order.draft_updated' => 'Planejamento atualizado', 'work_order.execution_started' => 'Execução iniciada', 'work_order.cancelled' => 'OS cancelada', 'work_order.completed' => 'OS concluída', 'work_order_revision.abandoned' => 'Revisão da OS abandonada', 'work_order_revision.draft_updated' => 'Revisão da OS atualizada', 'service_execution.recorded' => 'Visita registrada', 'service_execution_item.recorded' => 'Item de execução registrado', 'service_execution_item.updated' => 'Item de execução atualizado'];
            if ($proposal) {
                $labels += ['work_order.commercial_planning_applied' => 'Aceite aplicado ao planejamento', 'work_order.commercial_linked' => 'Aceite vinculado à OS', 'work_order.commercial_planning_pending' => 'Aplicação do aceite pendente'];
            }
            $changes += ['service_case.follow_up' => 'Acompanhamento interno atualizado', 'service_case.planning' => 'Planejamento do atendimento atualizado'];
        }
        $subjects['service_case'] = [$case->id];
        $labels += $changes;
        $events = DB::table('activity_logs as log')->join('users', 'users.id', '=', 'log.actor_user_id')
            ->where('log.tenant_id', $case->tenant_id)->where('log.customer_id', $case->customer_id)
            ->whereIn('log.action', array_keys($labels))->where(function ($query) use ($subjects) {
                foreach ($subjects as $type => $ids) {
                    $query->orWhere(fn ($q) => $q->where('log.subject_type', $type)->whereIn('log.subject_id', $ids));
                }
            })->select(['log.action', 'log.occurred_at', 'users.name', 'log.before_data->asset_code as asset_code'])
            ->selectRaw("CASE WHEN log.action = 'service_case.equipment_removed' THEN JSON_LENGTH(log.before_data, '$.items') END AS link_count")
            ->get()->map(function ($event) use ($labels) {
                $detail = null;
                if ($event->action === 'service_case.equipment_removed') {
                    $detail = $event->asset_code.match ((int) $event->link_count) {
                        0 => ' · Sem serviços vinculados',
                        1 => ' · 1 vínculo de serviço removido',
                        default => " · {$event->link_count} vínculos de serviço removidos",
                    };
                }

                return [Carbon::parse($event->occurred_at, 'UTC'), $labels[$event->action], $event->name, $detail];
            });
        if ($order || ($request && Gate::allows('recordCustody', $request))) {
            foreach (($order ?? $request)->custodyEvents()->with('recordedBy.user')->get() as $event) {
                $events->push([$event->occurred_at, 'Custódia · '.$event->event_type->getLabel(), $event->recordedBy->user->name, $event->asset_snapshot['tag'] ?? null]);
            }
        }

        return $events;
    }
}
