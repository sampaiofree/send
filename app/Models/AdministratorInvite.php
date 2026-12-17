<?php

namespace App\Models;

use App\Enums\AdministratorInvitePurpose;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Platform-only identity handover records; always query with explicit tenant selection. */
class AdministratorInvite extends Model
{
    protected $fillable = [
        'recipient_name', 'recipient_email', 'purpose', 'reason', 'expires_at',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'purpose' => AdministratorInvitePurpose::class,
            'expires_at' => 'immutable_datetime',
            'claimed_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }
}
