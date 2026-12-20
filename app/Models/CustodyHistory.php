<?php

namespace App\Models;

use App\Policies\AssetCustodyEventPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Read projection spanning the original request and its accepted order. */
#[UsePolicy(AssetCustodyEventPolicy::class)]
final class CustodyHistory extends AssetCustodyEvent
{
    protected $table = 'asset_custody_history';

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'related_order_id');
    }

    public function customerRequest(): BelongsTo
    {
        return $this->belongsTo(CustomerRequest::class, 'related_request_id');
    }

    public function context(): WorkOrder|CustomerRequest
    {
        return $this->workOrder ?? $this->customerRequest;
    }
}
