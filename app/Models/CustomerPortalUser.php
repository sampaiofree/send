<?php

namespace App\Models;

use App\Models\Concerns\PreservesCustomerRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerPortalUser extends Model
{
    use PreservesCustomerRecord;

    protected $fillable = ['customer_id', 'user_id', 'status', 'activated_at', 'disabled_at', 'access_version'];

    protected function casts(): array
    {
        return ['activated_at' => 'immutable_datetime', 'disabled_at' => 'immutable_datetime', 'access_version' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
