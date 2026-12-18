<?php

namespace App\Models\Builders;

use App\Models\ServiceExecutionItem;
use Illuminate\Auth\Access\AuthorizationException;

class ExecutionRecordBuilder extends TenantBuilder
{
    protected function assertMutableColumns(array $columns): void
    {
        parent::assertMutableColumns($columns);
        throw_unless($this->model instanceof ServiceExecutionItem && array_diff($columns, [
            'status', 'classification', 'performed_on', 'started_at', 'ended_at', 'non_execution_reason', 'notes', 'current_technical_record_id', 'updated_at',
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
