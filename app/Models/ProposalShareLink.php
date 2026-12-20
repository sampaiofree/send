<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class ProposalShareLink extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['token', 'digest', 'reason'];

    protected $casts = ['token' => 'encrypted', 'reason' => 'encrypted', 'revoked_at' => 'immutable_datetime'];
}
