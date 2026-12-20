<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProposalCommunication extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    public function revision(): BelongsTo
    {
        return $this->belongsTo(ProposalRevision::class, 'revision_id');
    }
}
