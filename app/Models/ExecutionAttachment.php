<?php

namespace App\Models;

use App\Models\Builders\ExecutionRecordBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExecutionAttachment extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'service_execution_id', 'execution_item_id', 'technical_record_id', 'stored_file_id', 'purpose', 'description', 'created_by_membership_id'];

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }

    public function newEloquentBuilder($query): ExecutionRecordBuilder
    {
        return new ExecutionRecordBuilder($query);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'stored_file_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ServiceExecutionItem::class, 'execution_item_id');
    }
}
