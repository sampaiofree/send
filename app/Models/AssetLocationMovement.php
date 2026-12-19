<?php

namespace App\Models;

use App\Models\Builders\ExecutionRecordBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetLocationMovement extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = ['asset_id', 'customer_id', 'actor_membership_id', 'previous_location', 'new_location', 'reason', 'occurred_at'];

    protected function casts(): array
    {
        return ['previous_location' => 'array', 'new_location' => 'array', 'occurred_at' => 'immutable_datetime'];
    }

    public function newEloquentBuilder($query): ExecutionRecordBuilder
    {
        return new ExecutionRecordBuilder($query);
    }

    protected function setKeysForSaveQuery($query)
    {
        throw new AuthorizationException;
    }

    public function delete()
    {
        throw new AuthorizationException;
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'actor_membership_id');
    }
}
