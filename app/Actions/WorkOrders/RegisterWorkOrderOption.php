<?php

namespace App\Actions\WorkOrders;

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
use App\Models\WorkOrder;
use App\Services\Authorization\AuthorizationTransaction;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class RegisterWorkOrderOption
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private ManageCustomers $customers,
        private SaveService $services,
        private SaveAsset $assets,
    ) {}

    public function customer(User $actor, ?WorkOrder $order, array $data): Customer
    {
        return $this->transaction->run(function () use ($actor, $order, $data) {
            $this->authorizeDraft($actor, $order);
            if ($order) {
                throw ValidationException::withMessages(['customer_id' => 'O cliente da OS é permanente.']);
            }

            return $this->customers->save($actor, null, Arr::only($data, [
                'person_type', 'legal_name', 'trade_name', 'tax_id', 'email', 'phones', 'notes',
            ]));
        });
    }

    public function contact(User $actor, ?WorkOrder $order, int $customerId, array $data): CustomerContact
    {
        return $this->transaction->run(function () use ($actor, $order, $customerId, $data) {
            $customer = $this->draftCustomer($actor, $order, $customerId);

            return $this->customers->saveContact($actor, $customer, null, $data);
        });
    }

    public function location(User $actor, ?WorkOrder $order, int $customerId, array $data): CustomerLocation
    {
        return $this->transaction->run(function () use ($actor, $order, $customerId, $data) {
            $customer = $this->draftCustomer($actor, $order, $customerId);

            return $this->customers->saveLocation($actor, $customer, null, $data);
        });
    }

    public function service(User $actor, ?WorkOrder $order, array $data): Service
    {
        return $this->transaction->run(function () use ($actor, $order, $data) {
            $this->authorizeDraft($actor, $order);

            return $this->services->execute($actor, null, ['active' => true] + $data + ['asset_type_ids' => []]);
        });
    }

    public function asset(User $actor, ?WorkOrder $order, int $customerId, int $serviceId, array $data): Asset
    {
        return $this->transaction->run(function () use ($actor, $order, $customerId, $serviceId, $data) {
            Gate::forUser($actor)->authorize('create', Asset::class);
            $this->draftCustomer($actor, $order, $customerId);

            $service = Service::query()->where('active', true)->lockForUpdate()->find($serviceId);
            if (! $service || ! $service->acceptsAssetType((int) ($data['asset_type_id'] ?? 0))) {
                throw ValidationException::withMessages(['asset_type_id' => 'Confira o serviço e selecione um tipo compatível.']);
            }

            return $this->assets->execute($actor, null, [
                'customer_id' => $customerId,
                'status' => AssetStatus::Active->value,
            ] + Arr::only($data, ['asset_type_id', 'name', 'tag', 'serial_number', 'manufacturer', 'model',
                'customer_location_id', 'location_detail', 'notes', 'confirm_duplicates']));
        });
    }

    private function draftCustomer(User $actor, ?WorkOrder $order, int $customerId): Customer
    {
        $draft = $this->authorizeDraft($actor, $order);
        $customer = Customer::query()->where('active', true)->lockForUpdate()->find($customerId);
        if (! $customer || ($draft && $draft->customer_id !== $customer->id)) {
            throw ValidationException::withMessages(['customer_id' => 'Confira o cliente da OS antes de cadastrar.']);
        }

        return $customer;
    }

    private function authorizeDraft(User $actor, ?WorkOrder $order): ?WorkOrder
    {
        $gate = Gate::forUser($actor);
        if (! $order) {
            $gate->authorize('create', WorkOrder::class);

            return null;
        }

        $draft = WorkOrder::query()->lockForUpdate()->findOrFail($order->id);
        $gate->authorize('update', $draft);

        return $draft;
    }
}
