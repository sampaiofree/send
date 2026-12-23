<?php

namespace App\Filament\Resources\CustomerRequestResource;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\AssetTypeVersion;
use App\Models\CustomerRequest;
use App\Services\Catalog\CatalogSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

// Each form render shares one lookup for the selected labels and one for the allowed schemas.
final class EquipmentOptions
{
    private array $fields = [];

    private array $selected = [];

    public function __construct(private readonly ?CustomerRequest $record) {}

    public function fields($livewire, mixed $id): array
    {
        if (! is_numeric($id) || ! isset($livewire->equipmentVersions[$id])) {
            return [];
        }
        if (! isset($this->fields[$id])) {
            $ids = collect($livewire->data['items'] ?? [])->pluck('asset_type_version_id')->push($id)->filter()->unique()->all();
            foreach (AssetTypeVersion::query()->whereKey(array_intersect(array_keys($livewire->equipmentVersions), $ids))->get() as $version) {
                $this->fields[$version->id] = $version->requestFields();
            }
        }

        return $this->fields[$id] ?? [];
    }

    public function search(?int $customer, string $search): array
    {
        $rows = $this->assets($customer)->select(['id', 'internal_code', 'name', 'tag', 'serial_number'])
            ->toBase()->lazyById(500)->mapWithKeys(fn ($row) => [$row->id => implode(' · ', array_filter([
                $row->internal_code, $row->name, $row->tag, $row->serial_number,
            ], filled(...)))]);

        return CatalogSearch::options($rows, $search, 30);
    }

    public function selected($livewire, ?int $id): ?string
    {
        if (! $id) {
            return null;
        }
        $customer = (int) ($livewire->data['customer_id'] ?? 0);
        if (! isset($this->selected[$customer]) || ! $this->selected[$customer]->has($id)) {
            $ids = collect($livewire->data['items'] ?? [])->pluck('asset_id')->push($id)->filter()->unique()->all();
            $this->selected[$customer] = $this->labels($this->assets($customer)->whereKey($ids));
        }

        return $this->selected[$customer]->get($id);
    }

    private function assets(?int $customer): Builder
    {
        return Asset::query()->where('customer_id', $this->record?->customer_id ?? $customer)
            ->where('status', AssetStatus::Active)->whereHas('assetType', fn ($type) => $type->where('active', true));
    }

    private function labels(Builder $query): Collection
    {
        $columns = ['internal_code', 'name', 'tag', 'serial_number'];

        return $query->get(['id', ...$columns])->mapWithKeys(fn ($asset) => [
            $asset->id => implode(' · ', array_filter($asset->only($columns), filled(...))),
        ]);
    }
}
