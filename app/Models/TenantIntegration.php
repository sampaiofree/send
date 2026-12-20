<?php

namespace App\Models;

use App\Enums\IntegrationChannel;
use App\Enums\IntegrationError;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;

class TenantIntegration extends Model
{
    use BelongsToTenant;

    protected $hidden = ['configuration'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'channel' => IntegrationChannel::class,
            'enabled' => 'boolean',
            'configuration' => 'encrypted:array',
            'last_error_code' => IntegrationError::class,
            'last_test_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
        ];
    }

    // Never decrypt a damaged original during dirty checking. The action compares
    // normalized plaintext before assigning a new encrypted value.
    public function originalIsEquivalent($key)
    {
        return $key === 'configuration'
            ? ($this->attributes[$key] ?? null) === ($this->original[$key] ?? null)
            : parent::originalIsEquivalent($key);
    }

    public function settings(): ?array
    {
        try {
            return $this->configuration;
        } catch (DecryptException) {
            return null;
        }
    }

    public function statusLabel(): string
    {
        return match (true) {
            ! $this->enabled => 'Desativado',
            $this->verified_at !== null => 'Teste concluído',
            $this->last_test_result === 'failure' => 'Falha no teste',
            default => 'Pendente de teste',
        };
    }
}
