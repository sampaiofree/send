<?php

namespace App\Models;

use App\Enums\TechnicalClassification;
use App\Models\Builders\TechnicalAuthorizationBuilder;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\TechnicalAuthorizationFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TechnicalAuthorization extends Model
{
    /** @use HasFactory<TechnicalAuthorizationFactory> */
    use BelongsToTenant {
        setKeysForSaveQuery as private setTenantKeysForSaveQuery;
    }

    use HasFactory;

    protected $fillable = [
        'classification', 'valid_from', 'valid_until', 'scope_notes',
    ];

    public function newEloquentBuilder($query): TechnicalAuthorizationBuilder
    {
        return new TechnicalAuthorizationBuilder($query);
    }

    protected function casts(): array
    {
        return [
            'classification' => TechnicalClassification::class,
            'valid_from' => 'immutable_date',
            'valid_until' => 'immutable_date',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    protected function setKeysForSaveQuery($query)
    {
        if ($this->isDirty(['tenant_user_id', 'service_id', 'classification', 'valid_from', 'valid_until', 'scope_notes', 'granted_by_membership_id', 'evidence_file_id'])
            || ($this->isDirty('revoked_at') && ($this->getRawOriginal('revoked_at') !== null || $this->revoked_at === null))) {
            throw new AuthorizationException;
        }

        return $this->setTenantKeysForSaveQuery($query);
    }

    public function delete()
    {
        throw new AuthorizationException;
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'tenant_user_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'evidence_file_id');
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'granted_by_membership_id');
    }
}
