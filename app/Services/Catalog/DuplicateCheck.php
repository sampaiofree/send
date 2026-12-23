<?php

namespace App\Services\Catalog;

use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Service;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class DuplicateCheck
{
    /** Called inside the tenant's authorization transaction, independently of the preview. */
    public static function verify(Model $record, array $data): array
    {
        $ids = self::rank($record::class, $data, $record, true);
        if ($ids && ! in_array($data['confirm_duplicates'] ?? false, [true, 1, '1'], true)) {
            throw ValidationException::withMessages(['confirm_duplicates' => 'Confira os registros encontrados e confirme se deseja salvar mesmo assim.']);
        }

        if ($ids) {
            return ['duplicates_confirmed' => true, 'duplicate_ids' => array_keys($ids)];
        }

        return $record instanceof Asset ? ['duplicates_confirmed' => false] : [];
    }

    public static function suggestions(string $model, array $data, ?Model $record): Collection
    {
        $scores = self::rank($model, $data, $record, false);
        if (! $scores) {
            return collect();
        }
        $with = match ($model) {
            Service::class => ['category', 'assetTypeLinks.assetType'],
            Asset::class => ['assetType'],
            default => [],
        };

        return $model::query()->whereKey(array_keys($scores))->with($with)->get()
            ->sortByDesc(fn ($match) => $scores[$match->id])
            ->map(fn ($match) => ['record' => $match, 'probable' => $scores[$match->id] >= 100]);
    }

    private static function rank(string $model, array $data, ?Model $record, bool $onlyProbable): array
    {
        $value = static fn ($key) => is_string($data[$key] ?? null) ? mb_substr($data[$key], 0, 255) : '';
        $name = CatalogSearch::normalize($value('name'));
        if ($model === Asset::class) {
            return self::assets($data, $record, $onlyProbable);
        }
        if ($name === '' || ($record && $value('name') === $record->name)) {
            return [];
        }
        $query = $model::query()->when($record, fn ($q) => $q->whereKeyNot($record->id))->select(['id', 'name']);
        if (! $onlyProbable && $model === Service::class) {
            $query->addSelect(['service_category_id', 'execution_modes']);
            if (is_array($data['asset_type_ids'] ?? null) && $types = array_filter($data['asset_type_ids'], 'is_numeric')) {
                $query->withExists(['assetTypeLinks as shared_type' => fn ($q) => $q->whereIn('asset_type_id', $types)]);
            }
        }
        $description = $model === AssetType::class && ! $onlyProbable ? CatalogSearch::normalize($value('description')) : '';
        if ($description !== '') {
            $query->selectRaw('LEFT(description, 255) as description');
        }

        // Read only comparison fields in batches. An exact match may be beyond the first page.
        $scores = [];
        foreach ($query->toBase()->lazyById(500) as $row) {
            $score = CatalogSearch::score($name, CatalogSearch::normalize($row->name), exactOnly: $onlyProbable);
            if (! $score) {
                continue;
            }
            if ($onlyProbable) {
                $scores[$row->id] = $score;
                if (count($scores) === 5) {
                    break;
                }

                continue;
            }
            if ($model === Service::class) {
                $score += ($row->service_category_id == ($data['service_category_id'] ?? null) ? 4 : 0)
                    + ($row->execution_modes === $value('execution_modes') ? 2 : 0) + (! empty($row->shared_type) ? 3 : 0);
            }
            if ($description !== '' && $description === CatalogSearch::normalize($row->description)) {
                $score += 3;
            }
            $scores[$row->id] = $score;
            arsort($scores);
            $scores = array_slice($scores, 0, 5, true);
        }

        return $scores;
    }

    private static function assets(array $data, ?Asset $record, bool $onlyProbable): array
    {
        $customer = $record?->customer_id ?? ($data['customer_id'] ?? null);
        if (! is_numeric($customer)) {
            return [];
        }
        $value = static fn ($key) => is_string($data[$key] ?? null) ? mb_substr($data[$key], 0, 255) : '';
        $scores = [];
        if (filled($value('tag')) || filled($value('serial_number'))) {
            $scores = Asset::query()->possibleDuplicates((int) $customer, $value('tag'), $value('serial_number'), $record?->id)
                ->orderBy('id')->limit(5)->pluck('id')->mapWithKeys(fn ($id) => [$id => 100])->all();
        }
        $type = $data['asset_type_id'] ?? null;
        if ($onlyProbable || count($scores) === 5 || ! is_numeric($type)) {
            return $scores;
        }
        $name = CatalogSearch::normalize($value('name'));
        $manufacturer = CatalogSearch::identifier($value('manufacturer'));
        $product = CatalogSearch::identifier($value('model'));
        if ($name === '' && ($manufacturer === '' || $product === '')) {
            return $scores;
        }
        $query = Asset::query()->where('customer_id', $customer)->where('asset_type_id', $type)
            ->when($record, fn ($q) => $q->whereKeyNot($record->id))->whereNotIn('id', array_keys($scores))
            ->select(['id', 'name', 'manufacturer', 'model']);
        foreach ($query->toBase()->lazyById(500) as $row) {
            $score = min(85, CatalogSearch::score($name, CatalogSearch::normalize($row->name)));
            if ($manufacturer !== '' && $product !== '' && $manufacturer === CatalogSearch::identifier($row->manufacturer)
                && $product === CatalogSearch::identifier($row->model)) {
                $score = max($score, 80);
            }
            if ($score) {
                $scores[$row->id] = $score;
                arsort($scores);
                $scores = array_slice($scores, 0, 5, true);
            }
        }

        return $scores;
    }
}
