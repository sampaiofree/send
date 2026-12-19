<?php

namespace App\Actions\Executions;

use App\Enums\PermissionKey;
use App\Enums\ServiceExecutionStatus;
use App\Models\CustomerLocation;
use App\Models\ServiceExecution;
use App\Models\TenantMembership;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Locations\ExecutionLocation;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class RecordServiceExecution
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit) {}

    public function create(User $actor, WorkOrder $record, string $registrationKey, array $input): ServiceExecution
    {
        return $this->transaction->run(function () use ($actor, $record, $registrationKey, $input) {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('recordExecution', $order);
            $member = $this->context->membership()->id;
            $existing = ServiceExecution::query()->where('registration_key', $registrationKey)->first();
            if ($existing) {
                abort_unless($existing->work_order_id === $order->id && $existing->created_by_membership_id === $member, 403);
                Gate::forUser($actor)->authorize('record', $existing);

                return $existing;
            }
            $data = Validator::make(array_merge($input, ['registration_key' => $registrationKey]), [
                'tenant_id' => 'missing', 'customer_id' => 'missing', 'work_order_id' => 'missing',
                'reference_work_order_revision_id' => 'missing',
                'registration_key' => 'required|uuid',
                'mode' => 'required|in:field,laboratory',
                'responsible_membership_id' => 'required|integer|min:1',
                'customer_location_id' => 'nullable|integer|min:1',
                'location_name' => 'nullable|string|max:255', 'location_kind' => 'nullable|in:own_laboratory,customer_location,other',
                'started_at' => 'nullable|date_format:Y-m-d H:i:s',
                'ended_at' => 'nullable|date_format:Y-m-d H:i:s',
                'notes' => 'nullable|string|max:10000',
            ])->validate();
            if ((int) $data['responsible_membership_id'] !== $member) {
                Gate::forUser($actor)->authorize(PermissionKey::WorkOrdersAssign->value);
            }
            $responsible = TenantMembership::query()->where('tenant_id', $this->context->tenantId())->where('status', 'active')
                ->whereNull('disabled_at')->whereHas('user', fn ($q) => $q->whereNull('disabled_at'))->lockForUpdate()->find($data['responsible_membership_id']);
            if (! $responsible) {
                $this->invalid('responsible_membership_id', 'Selecione um responsável ativo nesta empresa.');
            }

            $revision = $order->releasedRevision()->where('status', 'released')->lockForUpdate()->firstOrFail();
            $location = null;
            $kind = $data['location_kind'] ?? (filled($data['customer_location_id'] ?? null) ? 'customer_location' : (filled($data['location_name'] ?? null) ? 'other' : 'own_laboratory'));
            if ($kind === 'customer_location') {
                $location = CustomerLocation::query()->where('customer_id', $order->customer_id)->where('active', true)
                    ->lockForUpdate()->find($data['customer_location_id'] ?? null);
                if (! $location || $data['mode'] !== 'field') {
                    $this->invalid('customer_location_id', 'Selecione uma instalação ativa do cliente para atendimento em campo.');
                }
            }
            $tenant = $this->context->tenant();
            if ($kind === 'own_laboratory' && $data['mode'] === 'field') {
                $this->invalid('location_name', 'Informe o local efetivo da execução.');
            }
            $snapshot = ExecutionLocation::snapshot($kind, $location, $kind === 'other' ? ($data['location_name'] ?? null) : null, $tenant, 'location_name');
            $started = $this->actualDate($data['started_at'] ?? null, 'started_at');
            $ended = $this->actualDate($data['ended_at'] ?? null, 'ended_at');
            if ($ended && (! $started || $ended->lessThan($started))) {
                $this->invalid('ended_at', 'Informe o término a partir do início real do atendimento.');
            }
            $status = $ended ? ServiceExecutionStatus::Completed : ($started ? ServiceExecutionStatus::InProgress : ServiceExecutionStatus::Open);

            $execution = ServiceExecution::query()->create([
                'customer_id' => $order->customer_id, 'work_order_id' => $order->id,
                'reference_work_order_revision_id' => $revision->id, 'customer_location_id' => $location?->id,
                'mode' => $data['mode'], 'location_snapshot' => $snapshot, 'responsible_membership_id' => $responsible->id,
                'status' => $status, 'started_at' => $started, 'ended_at' => $ended, 'created_by_membership_id' => $member,
                'notes' => $data['notes'] ?? null, 'registration_key' => $registrationKey,
            ]);
            $this->audit->current($actor, 'service_execution.recorded', 'service_execution', $execution->id,
                after: $execution->only('work_order_id', 'reference_work_order_revision_id', 'mode', 'responsible_membership_id', 'status', 'started_at', 'ended_at'),
                customerId: $order->customer_id);
            if ($started) {
                $this->markOrderStarted($actor, $order);
            }

            return $execution;
        });
    }

    public function transition(User $actor, ServiceExecution $record, ServiceExecutionStatus $target, string $date): ServiceExecution
    {
        return $this->transaction->run(function () use ($actor, $record, $target, $date) {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->work_order_id);
            $execution = $order->executions()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('record', $execution);
            $field = $target === ServiceExecutionStatus::InProgress ? 'started_at' : 'ended_at';
            $actual = $this->actualDate($date, $field) ?? $this->invalid($field, 'Informe o horário real do atendimento.');
            if ($execution->status === $target && $execution->{$field}?->equalTo($actual)) {
                return $execution;
            }
            $allowed = ($execution->status === ServiceExecutionStatus::Open && $target === ServiceExecutionStatus::InProgress)
                || ($execution->status === ServiceExecutionStatus::InProgress && $target === ServiceExecutionStatus::Completed);
            if (! $allowed || ($target === ServiceExecutionStatus::Completed && $actual->lessThan($execution->started_at))) {
                $this->invalid($field, 'A situação ou a data informada não permite esta alteração.');
            }
            $execution->newQuery()->whereKey($execution->id)->transition($execution->status->value, ['status' => $target->value, $field => $actual]);
            $this->audit->current($actor, 'service_execution.status_changed', 'service_execution', $execution->id,
                ['status' => $execution->status->value], ['status' => $target->value, $field => $actual->toIso8601String(), 'work_order_id' => $order->id], customerId: $order->customer_id);
            $this->markOrderStarted($actor, $order);

            return $execution->refresh();
        });
    }

    private function actualDate(?string $value, string $field): ?CarbonImmutable
    {
        if (blank($value)) {
            return null;
        }
        Validator::make([$field => $value], [$field => 'date_format:Y-m-d H:i:s'])->validate();
        $date = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $value, $this->context->tenant()->timezone);
        if (! $date || $date->format('Y-m-d H:i:s') !== $value || $date->isFuture() || $date->utc()->year < 1000) {
            $this->invalid($field, 'Informe uma data e hora reais válidas, sem horário futuro.');
        }

        return $date->utc();
    }

    private function markOrderStarted(User $actor, WorkOrder $order): void
    {
        if ($order->newQuery()->whereKey($order->id)->markInProgress()) {
            $this->audit->current($actor, 'work_order.execution_started', 'work_order', $order->id,
                ['operational_status' => 'open'], ['operational_status' => 'in_progress'], customerId: $order->customer_id);
        }
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
