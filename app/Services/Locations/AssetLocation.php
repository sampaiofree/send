<?php

namespace App\Services\Locations;

use App\Enums\CustomerLocationType;
use App\Models\Asset;
use App\Models\CustomerLocation;

final class AssetLocation
{
    public function snapshot(Asset $asset): array
    {
        return $this->snapshotValues($asset->location, $asset->location_detail);
    }

    public function snapshotValues(?CustomerLocation $location, ?string $detail): array
    {
        return [
            'installation' => $location ? [
                'id' => $location->id, 'name' => $location->name, 'type' => $location->type->value,
                'type_name' => $location->type_name,
                'imo' => $location->type === CustomerLocationType::Vessel ? $location->imo_number : null,
            ] : null,
            'sector' => null,
            'location_detail' => $detail,
        ];
    }

    // Older movements and drafts store sector and detail separately.
    public static function detail(array $snapshot): ?string
    {
        $parts = [$snapshot['sector']['name'] ?? null, $snapshot['location_detail'] ?? null];
        $parts = array_filter($parts, fn ($part) => filled($part));

        return $parts ? implode(' – ', $parts) : null;
    }
}
