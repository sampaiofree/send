<?php

namespace App\Models;

use App\Models\Builders\ExecutionRecordBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class TechnicalRecord extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'execution_item_id', 'version_no', 'schema_key', 'schema_version', 'data', 'created_by_membership_id', 'change_reason', 'content_hash'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }

    public function newEloquentBuilder($query): ExecutionRecordBuilder
    {
        return new ExecutionRecordBuilder($query);
    }
}
