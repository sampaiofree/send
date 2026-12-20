<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Enums\IntegrationChannel;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CommunicationDelivery extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['payload', 'destination_hash'];

    protected $casts = ['payload' => 'encrypted:array', 'customized' => 'boolean', 'status' => DeliveryStatus::class, 'channel' => IntegrationChannel::class];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(CommunicationBatch::class, 'batch_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(CommunicationAttempt::class, 'delivery_id');
    }
}
