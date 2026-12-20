<?php

namespace App\Actions\Assets;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\AssetLocationMovement;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\CustomerLocation;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AssetTypes\SpecificationValidator;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Locations\AssetLocation;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class SaveAsset
{
    public function __construct(private AuthorizationTransaction $transaction, private SpecificationValidator $validator, private ActivityRecorder $audit) {}

    public function execute(User $actor, ?Asset $record, array $data): Asset
    {
        return $this->transaction->run(function () use ($actor, $record, $data) {
            $creating = $record === null;
            $asset = $creating ? new Asset : Asset::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize($creating ? 'create' : 'update', $creating ? Asset::class : $asset);

            $validated = Validator::make($data, [
                'customer_id' => ['required', 'integer', 'min:1'],
                'customer_location_id' => ['nullable', 'integer', 'min:1'],
                'customer_location_sector_id' => ['nullable', 'integer', 'min:1'],
                'sector_catalog_id' => ['nullable', 'integer', 'min:1'],
                'movement_reason' => ['nullable', 'string', 'max:10000'],
                'asset_type_id' => ['required', 'integer', 'min:1'],
                'asset_type_version_id' => [Rule::requiredIf(array_key_exists('specifications', $data)), 'integer', 'min:1'],
                'name' => ['nullable', 'string', 'max:255'],
                'tag' => ['nullable', 'string', 'max:120'],
                'serial_number' => ['nullable', 'string', 'max:120'],
                'manufacturer' => ['nullable', 'string', 'max:160'],
                'model' => ['nullable', 'string', 'max:160'],
                'location_detail' => ['nullable', 'string', 'max:255'],
                'specifications' => ['sometimes', 'array'],
                'status' => [$creating ? 'required' : 'sometimes', Rule::enum(AssetStatus::class)],
                'notes' => ['nullable', 'string', 'max:10000'],
                'confirm_duplicates' => ['sometimes', 'boolean'],
                'confirm_type_change' => ['sometimes', 'boolean'],
            ])->validate();

            $customer = Customer::query()->find($validated['customer_id']);
            if (! $customer || (! $customer->active && $asset->customer_id !== $customer->id)) {
                $this->fail('customer_id', 'Selecione um cliente ativo e disponível.');
            }
            if (! $creating && $asset->customer_id !== $customer->id) {
                $this->fail('customer_id', 'O equipamento deve permanecer vinculado ao mesmo cliente.');
            }
            $locationId = $validated['customer_location_id'] ?? null;
            $location = null;
            if ($locationId !== null) {
                $location = CustomerLocation::query()->where('customer_id', $customer->id)->find($locationId);
                if (! $location || ((! $location->active || ! $location->locationType->active) && $asset->customer_location_id !== $location->id)) {
                    $this->fail('customer_location_id', 'Selecione uma localização ativa deste cliente.');
                }
            }

            $locations = app(AssetLocation::class);
            $previousLocation = $creating ? null : $locations->snapshot($asset);
            $sectorId = $validated['customer_location_sector_id'] ?? null;
            if (! array_key_exists('sector_catalog_id', $validated) && ! array_key_exists('customer_location_sector_id', $validated) && $asset->customer_location_id == $locationId) {
                $sectorId = $asset->customer_location_sector_id;
            }
            $sector = $locations->sector($location, isset($validated['sector_catalog_id']) ? (int) $validated['sector_catalog_id'] : null, $sectorId ? (int) $sectorId : null, $asset);
            $validated['customer_location_sector_id'] = $sector?->id;

            $type = AssetType::query()->lockForUpdate()->find($validated['asset_type_id']);
            if (! $type || (! $type->active && $asset->asset_type_id !== $type->id)) {
                $this->fail('asset_type_id', 'Selecione um tipo de equipamento ativo e disponível.');
            }
            $sameType = $asset->exists && $asset->asset_type_id === $type->id;
            $versionId = $sameType ? $asset->asset_type_version_id : $type->current_version_id;
            if (isset($validated['asset_type_version_id']) && (int) $validated['asset_type_version_id'] !== $versionId) {
                $this->fail('asset_type_id', 'A versão dos campos técnicos mudou. Os valores preenchidos foram mantidos. Confira a versão vinculada antes de salvar.');
            }
            $version = $type->versions()->findOrFail($versionId);
            if (! $creating && ! $sameType && ! ($validated['confirm_type_change'] ?? false)) {
                $this->fail('confirm_type_change', 'Confirme a alteração do tipo e das especificações.');
            }

            foreach (['name', 'tag', 'serial_number', 'manufacturer', 'model', 'location_detail', 'notes'] as $field) {
                $validated[$field] = filled($validated[$field] ?? null) ? trim($validated[$field]) : null;
            }
            $validated['customer_location_id'] = $locationId;
            $validated['asset_type_version_id'] = $version->id;
            if (array_key_exists('specifications', $validated)) {
                $validated['specifications'] = $this->validator->values($version->schema, $validated['specifications'], requireComplete: false);
            } elseif (! $sameType) {
                $validated['specifications'] = [];
            }
            $duplicates = Asset::query()->possibleDuplicates($customer->id, $validated['tag'], $validated['serial_number'], $asset->id)->exists();
            if ($duplicates && ! ($validated['confirm_duplicates'] ?? false)) {
                $this->fail('confirm_duplicates', 'Confira os equipamentos com TAG ou número de série coincidentes e confirme para salvar.');
            }

            $before = $creating ? [] : $asset->only([...$asset->getFillable(), 'internal_code']);
            if (! $creating) {
                ksort($before['specifications']);
            }
            $asset->fill(Arr::except($validated, ['confirm_duplicates', 'confirm_type_change', 'sector_catalog_id', 'movement_reason']));
            if ($creating) {
                $tenant = Tenant::query()->findOrFail(app(TenantContext::class)->tenantId());
                $asset->internal_code = sprintf('EQP-%06d', $tenant->next_asset_number);
                $tenant->next_asset_number++;
                $tenant->save();
            }
            $locationChanged = ! $creating && $asset->isDirty(['customer_location_id', 'customer_location_sector_id', 'location_detail']);
            $asset->save();
            if ($locationChanged) {
                $this->recordMovement($actor, $asset, $previousLocation, $locations->snapshot($asset), $validated['movement_reason'] ?? null);
            }
            $after = $asset->only([...$asset->getFillable(), 'internal_code']);
            ksort($after['specifications']);
            if ($before !== $after) {
                $this->audit->current($actor, $creating ? 'asset.created' : 'asset.updated', 'asset', $asset->id, $before, $after, ['duplicates_confirmed' => $duplicates], $customer->id);
            }

            return $asset;
        });
    }

    public function move(User $actor, array $ids, array $data): void
    {
        $this->transaction->run(function () use ($actor, $ids, $data) {
            $assets = Asset::query()->whereKey(array_unique($ids))->orderBy('id')->lockForUpdate()->get();
            if ($assets->isEmpty() || $assets->count() !== count(array_unique($ids)) || $assets->pluck('customer_id')->unique()->count() !== 1) {
                $this->fail('customer_location_id', 'Selecione equipamentos do mesmo cliente.');
            }
            $locations = app(AssetLocation::class);
            $validated = Validator::make($data, [
                'customer_location_id' => 'nullable|integer|min:1',
                'sector_catalog_id' => 'nullable|integer|min:1',
                'location_detail' => 'nullable|string|max:255',
                'movement_reason' => 'nullable|string|max:10000',
            ])->validate();
            $location = filled($validated['customer_location_id'] ?? null)
                ? CustomerLocation::query()->where('customer_id', $assets->first()->customer_id)->find($validated['customer_location_id']) : null;
            if (filled($validated['customer_location_id'] ?? null) && ! $location) {
                $this->fail('customer_location_id', 'Selecione uma instalação ativa deste cliente.');
            }
            foreach ($assets as $asset) {
                Gate::forUser($actor)->authorize('update', $asset);
                if ($location && (! $location->active || ! $location->locationType->active) && $asset->customer_location_id !== $location->id) {
                    $this->fail('customer_location_id', 'A instalação ou o tipo da instalação está inativo.');
                }
                $before = $locations->snapshot($asset);
                $sector = $locations->sector($location, isset($validated['sector_catalog_id']) ? (int) $validated['sector_catalog_id'] : null, null, $asset);
                $asset->fill(['customer_location_id' => $location?->id, 'customer_location_sector_id' => $sector?->id,
                    'location_detail' => filled($validated['location_detail'] ?? null) ? trim($validated['location_detail']) : null]);
                if ($asset->isDirty()) {
                    $asset->save();
                    $this->recordMovement($actor, $asset, $before, $locations->snapshot($asset), $validated['movement_reason'] ?? null);
                }
            }
        });
    }

    private function recordMovement(User $actor, Asset $asset, array $before, array $after, ?string $reason): void
    {
        $movement = AssetLocationMovement::query()->create([
            'asset_id' => $asset->id, 'customer_id' => $asset->customer_id, 'actor_membership_id' => app(TenantContext::class)->membership()->id,
            'previous_location' => $before, 'new_location' => $after, 'reason' => filled($reason) ? trim($reason) : null, 'occurred_at' => now('UTC'),
        ]);
        $this->audit->current($actor, 'asset.location_moved', 'asset_location_movement', $movement->id, $before, $after, customerId: $asset->customer_id);
    }

    public function saveSpecifications(User $actor, Asset $record, int $expectedVersionId, array $expectedValues, array $values): Asset
    {
        return $this->transaction->run(function () use ($actor, $record, $expectedVersionId, $expectedValues, $values) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('update', $asset);

            $before = $asset->specifications;
            ksort($before);
            ksort($expectedValues);
            if ($asset->asset_type_version_id !== $expectedVersionId || $before !== $expectedValues) {
                $this->fail('specifications', 'As especificações foram alteradas em outra edição. Confira os valores preenchidos e reabra a página antes de salvar.');
            }

            $after = $this->validator->values($asset->schemaVersion->schema, $values, requireComplete: false);
            ksort($after);
            if ($before !== $after) {
                $asset->specifications = $after;
                $asset->save();
                $this->audit->current($actor, 'asset.specifications_updated', 'asset', $asset->id,
                    ['asset_type_version_id' => $expectedVersionId, 'specifications' => $before],
                    ['asset_type_version_id' => $expectedVersionId, 'specifications' => $after],
                    customerId: $asset->customer_id);
            }

            return $asset;
        });
    }

    public function changeStatus(User $actor, Asset $record, AssetStatus $status): Asset
    {
        return $this->transaction->run(function () use ($actor, $record, $status) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('update', $asset);
            $before = $asset->status;
            if ($before !== $status) {
                $asset->status = $status;
                $asset->save();
                $this->audit->current($actor, 'asset.status_changed', 'asset', $asset->id, ['status' => $before->value], ['status' => $status->value], customerId: $asset->customer_id);
            }

            return $asset;
        });
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
