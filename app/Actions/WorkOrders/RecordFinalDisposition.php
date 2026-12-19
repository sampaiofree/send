<?php

namespace App\Actions\WorkOrders;

use App\Enums\ExecutionDiscrepancyKind;
use App\Enums\ExecutionItemStatus;
use App\Models\DocumentDisposition;
use App\Models\OperationalAuthorization;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderItemDisposition;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use App\Services\WorkOrders\WorkOrderClosureReadiness;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class RecordFinalDisposition
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit, private WorkOrderClosureReadiness $readiness) {}

    public function execute(User $actor, WorkOrder $record, int $revisionId, string $target, int $targetId, array $input): void
    {
        $document = $target === 'document';
        abort_unless($document || $target === 'planning', 422);
        $data = Validator::make($input, [
            'disposition' => ['required', Rule::in($document ? ['waived', 'not_publish'] : ['waived', 'not_performed', 'substituted'])],
            'expected_remaining' => $document ? 'missing' : 'required|numeric|decimal:0,3|min:0.001|max:999999999.999',
            'quantity' => $document ? 'missing' : 'required|numeric|decimal:0,3|min:0.001|max:999999999.999',
            'discrepancy_id' => 'nullable|integer|min:1', 'reason' => 'required|string|max:10000',
            'authorized_by_name' => 'required|string|max:255', 'occurred_at' => 'required|date_format:Y-m-d H:i:s',
            'method' => ['required', Rule::in(array_keys(ReleaseWorkOrder::METHODS))], 'reference' => 'required|string|max:255',
        ])->validate();
        $occurred = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $data['occurred_at'], $this->context->tenant()->timezone);
        if ($occurred->isFuture() || $occurred->format('Y-m-d H:i:s') !== $data['occurred_at'] || $occurred->utc()->year < 1000) {
            $this->invalid('occurred_at', 'Informe a data real da autorização obtida.');
        }

        $this->transaction->run(function () use ($actor, $record, $revisionId, $document, $targetId, $data, $occurred) {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('reconcile', $order);
            if ($order->current_released_revision_id !== $revisionId) {
                $this->invalid('disposition', 'A revisão vigente mudou. Confira a destinação novamente.');
            }
            $inspection = $this->readiness->inspect($order);
            $executionId = null;
            $differenceId = null;
            if ($document) {
                $row = $inspection['documents'][$targetId] ?? null;
                if (! $row || $row['published'] || $row['destination']) {
                    $this->invalid('disposition', 'O documento não está disponível para esta destinação.');
                }
                $executionId = $targetId;
                $targetData = ['execution_item_id' => $targetId];
            } else {
                $row = $inspection['planning'][$targetId] ?? null;
                if (! $row || bccomp($row['remaining'], (string) $data['expected_remaining'], 3) !== 0) {
                    $this->invalid('quantity', 'O saldo mudou. Reabra a destinação e confira a quantidade disponível.');
                }
                if (bccomp($row['remaining'], (string) $data['quantity'], 3) < 0 || ($row['line']->asset_type_id && bccomp((string) $data['quantity'], (string) (int) $data['quantity'], 3) !== 0)) {
                    $this->invalid('quantity', 'Informe uma quantidade compatível com o saldo vigente.');
                }
                if ($data['disposition'] === 'substituted') {
                    $difference = $order->executionDiscrepancies()->with(['plannedItem', 'executionItem', 'currentResolution.authorization'])->find($data['discrepancy_id'] ?? null);
                    $actual = $difference?->executionItem;
                    $key = $actual?->asset_id.':'.$actual?->service_id;
                    if (! $actual?->asset_id || $actual->status !== ExecutionItemStatus::Performed || $difference->kind !== ExecutionDiscrepancyKind::Substitution->value
                        || $difference->status !== 'resolved' || $difference->blocking_status !== 'non_blocking' || $difference->currentResolution?->authorization?->decision !== 'authorized'
                        || $difference->plannedItem?->lineage_key !== $row['line']->lineage_key || $actual->service_id !== $row['line']->service_id
                        || bccomp((string) $data['quantity'], '1', 3) !== 0 || in_array($key, [...$inspection['fulfilled_assets'], ...$inspection['used_substitutions']], true)) {
                        $this->invalid('discrepancy_id', 'Selecione uma substituição executada, conciliada e ainda não contabilizada nesta linha.');
                    }
                    $executionId = $actual->id;
                    $differenceId = $difference->id;
                }
                $targetData = ['work_order_revision_item_id' => $targetId, 'quantity' => $data['quantity'], 'execution_item_id' => $executionId, 'discrepancy_id' => $differenceId];
            }
            $member = $this->context->membership()->id;
            $authorization = OperationalAuthorization::query()->create([
                'customer_id' => $order->customer_id, 'work_order_id' => $order->id, 'work_order_revision_id' => $revisionId, 'execution_item_id' => $executionId,
                'kind' => 'final_disposition', 'decision' => 'authorized', 'authorized_by_name' => $data['authorized_by_name'], 'occurred_at' => $occurred->utc(),
                'method' => $data['method'], 'reference' => $data['reference'], 'scope' => ($document ? 'Documento da execução #' : 'Item planejado #').$targetId.' — '.$data['disposition'].' — '.$data['reason'],
                'recorded_by_membership_id' => $member,
            ]);
            $model = $document ? DocumentDisposition::class : WorkOrderItemDisposition::class;
            $event = $model::query()->create($targetData + ['customer_id' => $order->customer_id, 'work_order_id' => $order->id, 'disposition' => $data['disposition'], 'reason' => $data['reason'], 'actor_membership_id' => $member, 'authorization_id' => $authorization->id]);
            $this->audit->current($actor, 'work_order.disposition_recorded', 'work_order', $order->id, after: ['type' => $model, 'event' => $event->attributesToArray(), 'authorization' => $authorization->attributesToArray()], customerId: $order->customer_id);
        });
    }

    public function reverse(User $actor, WorkOrder $record, string $target, int $eventId, string $reason): void
    {
        abort_unless(in_array($target, ['document', 'planning'], true), 422);
        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => 'required|string|max:10000'])->validate();
        $this->transaction->run(function () use ($actor, $record, $target, $eventId, $reason) {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('reconcile', $order);
            $model = $target === 'document' ? DocumentDisposition::class : WorkOrderItemDisposition::class;
            $original = $model::query()->where('work_order_id', $order->id)->active()->findOrFail($eventId);
            $data = $original->only($original->getFillable());
            $event = $model::query()->create(array_replace($data, ['reverses_disposition_id' => $original->id, 'actor_membership_id' => $this->context->membership()->id, 'reason' => $reason]));
            $this->audit->current($actor, 'work_order.disposition_reversed', 'work_order', $order->id, after: ['type' => $model, 'event' => $event->attributesToArray()], customerId: $order->customer_id);
        });
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
