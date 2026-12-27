<?php

namespace Tests\Fixtures;

use App\Models\Asset;
use App\Models\AssetType;
use Illuminate\Support\Str;

final class AssetFixture
{
    // Equipment already in the customer's inventory before the scenario begins.
    public static function existing(array $data): Asset
    {
        $asset = new Asset($data + [
            'asset_type_version_id' => AssetType::findOrFail($data['asset_type_id'])->current_version_id,
            'specifications' => [],
            'status' => 'active',
        ]);
        $asset->internal_code = 'TEST-'.Str::upper(Str::random(10));
        $asset->save();

        return $asset;
    }
}
