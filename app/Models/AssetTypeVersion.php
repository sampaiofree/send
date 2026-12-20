<?php

namespace App\Models;

use App\Models\Builders\AssetTypeVersionBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

class AssetTypeVersion extends Model
{
    use BelongsToTenant;

    public const REQUEST_ATTRIBUTES = ['manufacturer' => 'Fabricante', 'model' => 'Modelo'];

    public function requestFields(): array
    {
        $schema = $this->schema;
        $fields = [];
        foreach ($schema['request_attributes'] ?? [] as $key) {
            $fields[] = ['key' => $key, 'label' => self::REQUEST_ATTRIBUTES[$key], 'type' => 'string', 'max_length' => 160, 'required' => false];
        }

        return [...$fields, ...array_filter($schema['fields'], fn ($field) => $field['show_in_customer_request'] ?? false)];
    }

    protected $fillable = ['version_no', 'schema', 'created_by_membership_id', 'change_reason'];

    public function newEloquentBuilder($query): AssetTypeVersionBuilder
    {
        return new AssetTypeVersionBuilder($query);
    }

    protected function setKeysForSaveQuery($query)
    {
        throw new AuthorizationException;
    }

    public function delete()
    {
        throw new AuthorizationException;
    }

    protected function casts(): array
    {
        return ['schema' => 'array', 'version_no' => 'integer'];
    }
}
