<?php

namespace App\Models\Builders;

use App\Models\WorkOrderRevision;
use Illuminate\Auth\Access\AuthorizationException;

final class ServiceExecutionBuilder extends TenantBuilder
{
    protected function assertMutableColumns(array $columns): void
    {
        // Transitions use the dedicated operation under the tenant and order lock.
        throw new AuthorizationException;
    }

    public function transition(string $from, array $values): int
    {
        throw_unless(($from === 'open' && array_keys($values) === ['status', 'started_at'] && $values['status'] === 'in_progress')
            || ($from === 'in_progress' && array_keys($values) === ['status', 'ended_at'] && $values['status'] === 'completed'), AuthorizationException::class);

        return $this->where('status', $from)->toBase()->update($values + ['updated_at' => now('UTC')]);
    }

    public function delete()
    {
        throw new AuthorizationException;
    }

    public function forceDelete()
    {
        throw new AuthorizationException;
    }

    public function insert(array $values): bool
    {
        throw new AuthorizationException;
    }

    public function insertGetId(array $values, $sequence = null)
    {
        $revision = WorkOrderRevision::query()->where('work_order_id', $values['work_order_id'] ?? null)
            ->where('customer_id', $values['customer_id'] ?? null)->where('status', 'released')->find($values['reference_work_order_revision_id'] ?? null);
        throw_unless($revision, AuthorizationException::class);

        return parent::insertGetId($values, $sequence);
    }
}
