<?php

namespace App\Models\Builders;

use App\Models\ExecutionDiscrepancy;
use App\Models\ServiceExecutionItem;
use Illuminate\Auth\Access\AuthorizationException;

class ExecutionRecordBuilder extends TenantBuilder
{
    public function projectDiscrepancy(array $values): int
    {
        throw_unless($this->model instanceof ExecutionDiscrepancy && array_diff(array_keys($values), ['impact', 'scope', 'blocking_status', 'status', 'current_resolution_id']) === [], AuthorizationException::class);

        return $this->toBase()->update($values + ['updated_at' => now('UTC')]);
    }

    protected function assertMutableColumns(array $columns): void
    {
        parent::assertMutableColumns($columns);
        throw_unless($this->model instanceof ServiceExecutionItem && array_diff($columns, [
            'assignment_version', 'queued', 'responsible_membership_id', 'asset_id', 'asset_snapshot', 'owns_equipment_link', 'status', 'classification', 'performed_on', 'started_at', 'ended_at', 'non_execution_reason', 'notes', 'current_technical_record_id', 'updated_at',
        ]) === [], AuthorizationException::class);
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
}
