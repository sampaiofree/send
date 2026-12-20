<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class CommunicationAttempt extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['receipt'];

    protected $casts = ['receipt' => 'encrypted:array', 'finished_at' => 'immutable_datetime'];
}
