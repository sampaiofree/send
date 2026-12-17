<?php

namespace Tests\Fixtures;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

// Exercise the reusable operational scope on an existing identity table,
// without introducing a business model or a production migration.
class ScopedMembershipRecord extends Model
{
    use BelongsToTenant;

    protected $table = 'tenant_user';

    protected $fillable = ['user_id', 'status', 'joined_at'];
}
