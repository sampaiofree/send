<?php

namespace App\Services\Locations;

use App\Models\Asset;
use App\Models\CustomerLocation;
use App\Models\CustomerLocationSector;
use App\Models\SectorCatalog;
use Illuminate\Validation\ValidationException;

final class AssetLocation
{
    public function sector(?CustomerLocation $location, ?int $catalogId, ?int $linkId, Asset $asset): ?CustomerLocationSector
    {
        if (! $catalogId && ! $linkId) {
            return null;
        }
        if (! $location) {
            $this->invalid();
        }
        if ($linkId) {
            $link = $location->sectors()->find($linkId);
            if (! $link || ($catalogId && $link->sector_catalog_id !== $catalogId)) {
                $this->invalid();
            }
            $catalogId = $link->sector_catalog_id;
        }
        $catalog = SectorCatalog::query()->where('customer_location_type_id', $location->customer_location_type_id)->find($catalogId);
        if (! $catalog) {
            $this->invalid();
        }
        $link = $location->sectors()->where('sector_catalog_id', $catalog->id)->first();
        if ((! $catalog->active || ! $location->locationType->active || ! $location->active) && (! $link || $asset->customer_location_sector_id !== $link->id)) {
            $this->invalid();
        }

        return $link ?? $location->sectors()->create([
            'customer_id' => $location->customer_id, 'customer_location_type_id' => $location->customer_location_type_id,
            'sector_catalog_id' => $catalog->id,
        ]);
    }

    public function snapshot(Asset $asset): array
    {
        $location = $asset->location()->with('locationType')->first();
        $sector = $asset->locationSector()->with('catalog')->first();

        return $this->snapshotValues($location, $sector, $asset->location_detail);
    }

    public function snapshotValues(?CustomerLocation $location, ?CustomerLocationSector $sector, ?string $detail): array
    {
        return [
            'installation' => $location ? [
                'id' => $location->id, 'name' => $location->name, 'type' => $location->type->value,
                'type_id' => $location->customer_location_type_id, 'type_name' => $location->locationType->name,
                'imo' => $location->imo_number,
            ] : null,
            'sector' => $sector ? ['id' => $sector->id, 'catalog_id' => $sector->sector_catalog_id, 'name' => $sector->catalog->name] : null,
            'location_detail' => $detail,
        ];
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['sector_catalog_id' => 'Selecione um setor disponível desta instalação.']);
    }
}
