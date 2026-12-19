<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class EmployeeInvite extends Model
{
    use BelongsToTenant;

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'claimed_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->claimed_at !== null => 'Utilizado',
            $this->revoked_at !== null => 'Revogado',
            $this->expires_at->isPast() => 'Expirado',
            default => 'Pendente',
        };
    }
}
