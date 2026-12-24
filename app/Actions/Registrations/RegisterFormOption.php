<?php

namespace App\Actions\Registrations;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Locations\ManageLocationCatalog;
use App\Actions\Services\SaveService;
use App\Actions\Services\SaveServiceCategory;
use App\Enums\AssetStatus;
use App\Enums\ServiceCompatibility;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\CustomerLocation;
use App\Models\CustomerLocationType;
use App\Models\SectorCatalog;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Authorization\AuthorizationTransaction;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class RegisterFormOption
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private ManageCustomers $customers,
        private SaveService $services,
        private SaveAsset $assets,
        private SaveAssetType $assetTypes,
        private SaveServiceCategory $categories,
        private ManageLocationCatalog $locations,
    ) {}

    public function customer(User $actor, RegistrationContext $context, array $data): Customer
    {
        return $this->transaction->run(function () use ($actor, $context, $data) {
            $context->authorize($actor, Customer::class);

            return $this->customers->save($actor, null, Arr::only($data, [
                'person_type', 'legal_name', 'trade_name', 'tax_id', 'email', 'phones', 'notes',
            ]));
        });
    }

    public function contact(User $actor, RegistrationContext $context, int $customerId, array $data): CustomerContact
    {
        return $this->transaction->run(function () use ($actor, $context, $customerId, $data) {
            $context->authorize($actor, CustomerContact::class, $customerId);
            $customer = $this->activeCustomer($customerId);

            return $this->customers->saveContact($actor, $customer, null, $data);
        });
    }

    public function location(User $actor, RegistrationContext $context, int $customerId, array $data): CustomerLocation
    {
        return $this->transaction->run(function () use ($actor, $context, $customerId, $data) {
            $context->authorize($actor, CustomerLocation::class, $customerId);
            $customer = $this->activeCustomer($customerId);

            return $this->customers->saveLocation($actor, $customer, null, $data);
        });
    }

    public function service(User $actor, RegistrationContext $context, array $data): Service
    {
        return $this->transaction->run(function () use ($actor, $context, $data) {
            $context->authorize($actor, Service::class);

            return $this->services->execute($actor, null, ['active' => true] + $data + ['asset_type_ids' => []]);
        });
    }

    public function serviceCategory(User $actor, RegistrationContext $context, array $data): ServiceCategory
    {
        return $this->transaction->run(function () use ($actor, $context, $data) {
            $context->authorize($actor, ServiceCategory::class);

            return $this->categories->execute($actor, null, ['active' => true] + Arr::only($data, ['name', 'description', 'confirm_duplicates']));
        });
    }

    public function locationType(User $actor, RegistrationContext $context, array $data): CustomerLocationType
    {
        return $this->transaction->run(function () use ($actor, $context, $data) {
            $context->authorize($actor, CustomerLocationType::class);

            return $this->locations->saveType($actor, null, Arr::only($data, ['name']));
        });
    }

    public function sector(User $actor, RegistrationContext $context, int $customerId, int $locationId, array $data): SectorCatalog
    {
        return $this->transaction->run(function () use ($actor, $context, $customerId, $locationId, $data) {
            $context->authorize($actor, SectorCatalog::class, $customerId);
            $location = $this->activeCustomer($customerId)->locations()->where('active', true)->lockForUpdate()->findOrFail($locationId);

            return $this->locations->saveSector($actor, $location->customer_location_type_id, null, $data);
        });
    }

    public function assetType(User $actor, RegistrationContext $context, ?int $customerId, array $data, ?int $serviceId = null): AssetType
    {
        return $this->transaction->run(function () use ($actor, $context, $customerId, $data, $serviceId) {
            $context->authorize($actor, AssetType::class, $customerId, $serviceId);
            if ($serviceId !== null && Service::query()->where('active', true)->lockForUpdate()->find($serviceId)?->equipmentCompatibility() !== ServiceCompatibility::All) {
                throw ValidationException::withMessages(['name' => 'Escolha um dos tipos compatíveis cadastrados para o serviço.']);
            }

            return $this->assetTypes->execute($actor, null, [
                'active' => true,
                'fields' => [],
            ] + Arr::only($data, ['name', 'description', 'confirm_duplicates']));
        });
    }

    public function asset(User $actor, RegistrationContext $context, int $customerId, ?int $serviceId, array $data): Asset
    {
        return $this->transaction->run(function () use ($actor, $context, $customerId, $serviceId, $data) {
            Gate::forUser($actor)->authorize('create', Asset::class);
            $context->authorize($actor, Asset::class, $customerId, $serviceId);
            $this->activeCustomer($customerId);

            if ($serviceId !== null) {
                $service = Service::query()->where('active', true)->lockForUpdate()->find($serviceId);
                if (! $service || ! $service->acceptsAssetType((int) ($data['asset_type_id'] ?? 0))) {
                    throw ValidationException::withMessages(['asset_type_id' => 'Confira o serviço e selecione um tipo compatível.']);
                }
            }

            return $this->assets->execute($actor, null, [
                'customer_id' => $customerId,
                'status' => AssetStatus::Active->value,
            ] + Arr::only($data, ['asset_type_id', 'name', 'tag', 'serial_number', 'manufacturer', 'model',
                'customer_location_id', 'sector_catalog_id', 'location_detail', 'notes', 'confirm_duplicates']));
        });
    }

    public function existing(User $actor, RegistrationContext $context, string $model, int $id, ?int $customerId, ?int $serviceId): Asset|AssetType|Service|ServiceCategory|null
    {
        return $this->transaction->run(function () use ($actor, $context, $model, $id, $customerId, $serviceId) {
            throw_unless(in_array($model, [Asset::class, AssetType::class, Service::class, ServiceCategory::class], true), \InvalidArgumentException::class);
            Gate::forUser($actor)->authorize('create', $model);
            $context->authorize($actor, $model, $customerId, $serviceId);
            if ($model === Asset::class) {
                $this->activeCustomer((int) $customerId);
                $asset = Asset::query()->where('customer_id', $customerId)->where('status', AssetStatus::Active)
                    ->whereHas('assetType', fn ($q) => $q->where('active', true))->find($id);
                if ($asset && $serviceId !== null && ! Service::query()->where('active', true)->find($serviceId)?->acceptsAssetType($asset->asset_type_id)) {
                    return null;
                }

                return $asset;
            }
            if ($model === AssetType::class && $serviceId !== null && ! Service::query()->where('active', true)->find($serviceId)?->acceptsAssetType($id)) {
                return null;
            }

            return $model::query()->where('active', true)->find($id);
        });
    }

    private function activeCustomer(int $customerId): Customer
    {
        $customer = Customer::query()->where('active', true)->lockForUpdate()->find($customerId);
        if (! $customer) {
            throw ValidationException::withMessages(['customer_id' => 'Selecione um cliente ativo e disponível.']);
        }

        return $customer;
    }
}
