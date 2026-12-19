<?php

namespace App\Actions\Registrations;

use App\Actions\Assets\SaveAsset;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Services\SaveService;
use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\CustomerLocation;
use App\Models\Service;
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

    private function activeCustomer(int $customerId): Customer
    {
        $customer = Customer::query()->where('active', true)->lockForUpdate()->find($customerId);
        if (! $customer) {
            throw ValidationException::withMessages(['customer_id' => 'Selecione um cliente ativo e disponível.']);
        }

        return $customer;
    }
}
