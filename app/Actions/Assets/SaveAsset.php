<?php

namespace App\Actions\Assets;

use App\Actions\Certificates\ArchiveRegistration;
use App\Actions\Registrations\RegistrationContext;
use App\Actions\ServiceCases\IdentifyCaseEquipment;
use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\AssetLocationMovement;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\CustomerLocation;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AssetTypes\SpecificationValidator;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Catalog\DuplicateCheck;
use App\Services\Locations\AssetLocation;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class SaveAsset
{
    private const LOCATION_RULES = [
        'customer_location_id' => 'nullable|integer|min:1',
        'location_detail' => 'nullable|string|max:512',
        'movement_reason' => 'nullable|string|max:10000',
        'customer_location_sector_id' => 'prohibited',
        'sector_catalog_id' => 'prohibited',
    ];

    public function __construct(private AuthorizationTransaction $transaction, private SpecificationValidator $validator, private ActivityRecorder $audit) {}

    public function execute(User $actor, ?Asset $record, array $data, ?RegistrationContext $context = null, ?int $serviceId = null): Asset
    {
        return $this->transaction->run(function () use ($actor, $record, $data, $context, $serviceId) {
            $creating = $record === null;
            $asset = $creating ? new Asset : Asset::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize($creating ? 'create' : 'update', $creating ? [Asset::class, $context] : $asset);
            if ($creating) {
                $context->authorize($actor, Asset::class, (int) ($data['customer_id'] ?? 0), $serviceId);
                if ($serviceId !== null) {
                    $service = Service::query()->where('active', true)->lockForUpdate()->find($serviceId);
                    if (! $service || ! $service->acceptsAssetType((int) ($data['asset_type_id'] ?? 0))) {
                        $this->fail('asset_type_id', 'Confira o serviço e selecione um tipo compatível.');
                    }
                }
            }

            $validated = Validator::make($data, [
                'customer_id' => ['required', 'integer', 'min:1'],
                ...self::LOCATION_RULES,
                'asset_type_id' => ['required', 'integer', 'min:1'],
                'asset_type_version_id' => [Rule::requiredIf(array_key_exists('specifications', $data)), 'integer', 'min:1'],
                'name' => ['nullable', 'string', 'max:255'],
                'tag' => ['nullable', 'string', 'max:120'],
                'serial_number' => ['nullable', 'string', 'max:120'],
                'manufacturer' => ['nullable', 'string', 'max:160'],
                'model' => ['nullable', 'string', 'max:160'],
                'specifications' => ['sometimes', 'array'],
                'status' => [$creating ? 'required' : 'sometimes', Rule::enum(AssetStatus::class)],
                'notes' => ['nullable', 'string', 'max:10000'],
                'confirm_duplicates' => ['sometimes', 'boolean'],
                'confirm_type_change' => ['sometimes', 'boolean'],
            ])->validate();

            $customer = Customer::query()->when($creating, fn ($query) => $query->lockForUpdate())->find($validated['customer_id']);
            if (! $customer || (! $customer->active && $asset->customer_id !== $customer->id)) {
                $this->fail('customer_id', 'Selecione um cliente ativo e disponível.');
            }
            if (! $creating && $asset->customer_id !== $customer->id) {
                $this->fail('customer_id', 'O equipamento deve permanecer vinculado ao mesmo cliente.');
            }
            $locationId = Arr::get($validated, 'customer_location_id', $asset->customer_location_id);
            $location = null;
            if ($locationId !== null) {
                $location = CustomerLocation::query()->where('customer_id', $customer->id)->find($locationId);
                if (! $location || (! $location->active && $asset->customer_location_id !== $location->id)) {
                    $this->fail('customer_location_id', 'Selecione uma localização ativa deste cliente.');
                }
            }

            $locations = app(AssetLocation::class);
            $previousLocation = $creating ? null : $locations->snapshot($asset);
            if ($asset->customer_location_id === $location?->id) {
                $validated += ['location_detail' => $asset->location_detail];
            }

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
            $review = DuplicateCheck::verify($asset, $validated);

            $before = $creating ? [] : $asset->only([...$asset->getFillable(), 'internal_code']);
            if (! $creating) {
                ksort($before['specifications']);
            }
            $asset->fill(Arr::only($validated, $asset->getFillable()));
            $asset->unsetRelation('location');
            if ($creating) {
                $tenant = Tenant::query()->findOrFail(app(TenantContext::class)->tenantId());
                $asset->internal_code = sprintf('EQP-%06d', $tenant->next_asset_number);
                $tenant->next_asset_number++;
                $tenant->save();
            }
            $locationChanged = ! $creating && $asset->isDirty(['customer_location_id', 'location_detail']);
            $asset->save();
            if ($locationChanged) {
                $this->recordMovement($actor, $asset, $previousLocation, $locations->snapshotValues($location, $asset->location_detail), $validated['movement_reason'] ?? null);
            }
            $after = $asset->only([...$asset->getFillable(), 'internal_code']);
            ksort($after['specifications']);
            if ($before !== $after) {
                $this->audit->current($actor, $creating ? 'asset.created' : 'asset.updated', 'asset', $asset->id, $before, $after, $review, $customer->id);
            }
            if ($creating && ! $context instanceof ArchiveRegistration) {
                app(IdentifyCaseEquipment::class)->execute($actor, $context, [$asset->id]);
            }

            return $asset;
        });
    }

    public function move(User $actor, array $ids, array $data): void
    {
        $this->transaction->run(function () use ($actor, $ids, $data) {
            $assets = Asset::query()->with('location')->whereKey(array_unique($ids))->orderBy('id')->lockForUpdate()->get();
            if ($assets->isEmpty() || $assets->count() !== count(array_unique($ids)) || $assets->pluck('customer_id')->unique()->count() !== 1) {
                $this->fail('customer_location_id', 'Selecione equipamentos do mesmo cliente.');
            }
            $locations = app(AssetLocation::class);
            $validated = Validator::make($data, self::LOCATION_RULES)->validate();
            $location = filled($validated['customer_location_id'] ?? null)
                ? CustomerLocation::query()->where('customer_id', $assets->first()->customer_id)->find($validated['customer_location_id']) : null;
            if (filled($validated['customer_location_id'] ?? null) && ! $location) {
                $this->fail('customer_location_id', 'Selecione uma instalação ativa deste cliente.');
            }
            $detail = filled($validated['location_detail'] ?? null) ? trim($validated['location_detail']) : null;
            $destination = $locations->snapshotValues($location, $detail);
            foreach ($assets as $asset) {
                Gate::forUser($actor)->authorize('update', $asset);
                if ($location && ! $location->active && $asset->customer_location_id !== $location->id) {
                    $this->fail('customer_location_id', 'A instalação está inativa.');
                }
                $before = $locations->snapshot($asset);
                $asset->fill(['customer_location_id' => $location?->id, 'location_detail' => $detail]);
                if ($asset->isDirty()) {
                    $asset->save();
                    $this->recordMovement($actor, $asset, $before, $destination, $validated['movement_reason'] ?? null);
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
