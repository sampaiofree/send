<?php

namespace App\Filament\Support;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\Catalog\CatalogSearch;
use App\Services\Catalog\DuplicateCheck;
use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use stdClass;

final class CatalogFields
{
    public static function assetLabel(Asset|stdClass $asset): string
    {
        return implode(' · ', array_filter([
            $asset->internal_code, $asset->name, filled($asset->tag) ? 'TAG '.$asset->tag : null, $asset->serial_number,
        ], filled(...)));
    }

    public static function searchable(Select $field): void
    {
        $field->searchable()->getSearchResultsUsing(fn (Select $component, string $search) => CatalogSearch::options($component->getOptions(), $search, $component->getOptionsLimit()));
    }

    public static function watch(TextInput $field): void
    {
        $field->live(debounce: 450)->afterStateUpdated(fn (Set $set) => $set('confirm_duplicates', false));
    }

    public static function review(string $model, bool $quick, ?int $customerId = null, ?int $serviceId = null, ?Closure $canReuse = null): array
    {
        $keys = match ($model) {
            Asset::class => ['customer_id', 'asset_type_id', 'name', 'tag', 'serial_number', 'manufacturer', 'model'],
            Service::class => ['name', 'service_category_id', 'execution_modes', 'asset_type_ids'],
            AssetType::class => ['name', 'description'],
            ServiceCategory::class => ['name'],
        };
        $matches = static function (Get $get, ?Model $record) use ($model, $keys, $customerId): Collection {
            static $previous, $results;
            $data = [];
            foreach ($keys as $key) {
                $data[$key] = $get($key);
            }
            if ($customerId !== null) {
                $data['customer_id'] = $customerId;
            }
            $record = $record instanceof $model ? $record : null;
            $state = [$record?->id, $data];
            if ($previous !== $state) {
                Gate::authorize('viewAny', $model);
                $results = DuplicateCheck::suggestions($model, $data, $record);
                $previous = $state;
            }

            return $results;
        };
        $probable = fn (Get $get, ?Model $record) => $matches($get, $record)->contains('probable', true);

        return [
            Callout::make(fn (Get $get, ?Model $record) => $probable($get, $record)
                ? ($model === Asset::class ? 'Possíveis equipamentos duplicados' : 'Possível cadastro duplicado')
                : 'Encontramos cadastros semelhantes')
                ->warning()->extraAttributes(['role' => 'status'])->columnSpanFull()
                ->visible(fn (Get $get, ?Model $record) => $matches($get, $record)->isNotEmpty())
                ->description(function (Get $get, ?Model $record) use ($matches, $quick, $serviceId, $canReuse) {
                    $service = $serviceId === null ? null : Service::query()->with('assetTypeLinks')->find($serviceId);
                    $rows = $matches($get, $record)->map(function ($match) use ($quick, $service, $serviceId, $canReuse) {
                        $item = $match['record'];
                        $active = $item instanceof Asset ? $item->status === AssetStatus::Active && $item->assetType->active : $item->active;
                        $available = $serviceId === null || ($item instanceof Asset && $service?->acceptsAssetType($item->asset_type_id));

                        return $match + ['reuse' => $quick && $active && $available && (! $canReuse || $canReuse($item))];
                    });

                    return new HtmlString(view('filament.components.catalog-matches', ['matches' => $rows])->render());
                }),
            Checkbox::make('confirm_duplicates')->default(false)->visible($probable)->columnSpanFull()
                ->label('Conferi os registros e quero salvar mesmo assim.'),
        ];
    }
}
