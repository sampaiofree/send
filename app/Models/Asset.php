<?php

namespace App\Models;

use App\Enums\AssetStatus;
use App\Models\Builders\AssetBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Asset extends Model
{
    use BelongsToTenant {
        setKeysForSaveQuery as private setTenantKeysForSaveQuery;
    }

    protected $fillable = [
        'customer_id', 'customer_location_id', 'customer_location_sector_id', 'asset_type_id', 'asset_type_version_id',
        'name', 'tag', 'serial_number', 'manufacturer', 'model', 'location_detail',
        'specifications', 'status', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'customer_id' => 'integer', 'customer_location_id' => 'integer', 'customer_location_sector_id' => 'integer',
            'asset_type_id' => 'integer', 'asset_type_version_id' => 'integer',
            'specifications' => 'array', 'status' => AssetStatus::class,
        ];
    }

    public function newEloquentBuilder($query): AssetBuilder
    {
        return new AssetBuilder($query);
    }

    protected function setKeysForSaveQuery($query)
    {
        throw_if($this->isDirty(['id', 'internal_code', 'customer_id']), AuthorizationException::class);

        return $this->setTenantKeysForSaveQuery($query);
    }

    public function delete()
    {
        throw new AuthorizationException;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(CustomerLocation::class, 'customer_location_id');
    }

    public function locationSector(): BelongsTo
    {
        return $this->belongsTo(CustomerLocationSector::class, 'customer_location_sector_id');
    }

    public function executionItems(): HasMany
    {
        return $this->hasMany(ServiceExecutionItem::class);
    }

    public function locationFingerprint(): string
    {
        return hash('sha256', json_encode($this->only('id', 'customer_location_id', 'customer_location_sector_id', 'location_detail'), JSON_THROW_ON_ERROR));
    }

    public function locationMovements(): HasMany
    {
        return $this->hasMany(AssetLocationMovement::class);
    }

    public function assetType(): BelongsTo
    {
        return $this->belongsTo(AssetType::class);
    }

    public function schemaVersion(): BelongsTo
    {
        return $this->belongsTo(AssetTypeVersion::class, 'asset_type_version_id');
    }

    public function scopePossibleDuplicates(Builder $query, int $customerId, ?string $tag, ?string $serial, ?int $exceptId = null): Builder
    {
        return $query->where('customer_id', $customerId)
            ->when($exceptId, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->where(function (Builder $query) use ($tag, $serial) {
                $query->whereRaw('1 = 0');
                foreach (['tag' => $tag, 'serial_number' => $serial] as $column => $value) {
                    if (blank($value)) {
                        continue;
                    }
                    $query->orWhere($column, trim($value));
                    $normalized = preg_replace('/[^\pL\pN]/u', '', $value);
                    if ($normalized !== '') {
                        $query->orWhereRaw("REGEXP_REPLACE({$column}, '[^[:alnum:]]', '') = ?", [$normalized]);
                    }
                }
            });
    }
}
