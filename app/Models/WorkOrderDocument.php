<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrderDocument extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'work_order_revision_id', 'snapshot_hash', 'template_hash', 'template'];

    public function revision(): BelongsTo
    {
        return $this->belongsTo(WorkOrderRevision::class, 'work_order_revision_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'stored_file_id');
    }
}
