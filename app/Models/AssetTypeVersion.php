<?php

namespace App\Models;

use App\Models\Builders\AssetTypeVersionBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

class AssetTypeVersion extends Model
{
    use BelongsToTenant;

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
