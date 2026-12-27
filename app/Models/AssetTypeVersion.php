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

    public function requestFields(bool $originalLabels = false): array
    {
        $fields = [];
        foreach (self::REQUEST_ATTRIBUTES as $key => $label) {
            $fields[] = ['key' => $key, 'label' => $label, 'type' => 'string', 'max_length' => 160, 'required' => false];
        }
        foreach ($this->schema['fields'] as $field) {
            if (! ($field['show_in_customer_request'] ?? false)) {
                continue;
            }
            if (! $originalLabels) {
                $field['label'] = self::requestTechnicalLabel($field['label']);
            }
            $fields[] = $field;
        }

        return $fields;
    }

    public static function requestTechnicalLabel(string $label): string
    {
        return array_any(self::REQUEST_ATTRIBUTES, fn ($basic) => mb_strtolower($basic) === mb_strtolower(trim($label)))
            ? $label.' (campo técnico)' : $label;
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
