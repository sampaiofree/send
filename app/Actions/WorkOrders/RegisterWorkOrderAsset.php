<?php

namespace App\Actions\WorkOrders;

use App\Actions\Assets\SaveAsset;
use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Authorization\AuthorizationTransaction;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class RegisterWorkOrderAsset
{
    public function __construct(private AuthorizationTransaction $transaction, private SaveAsset $save) {}

    public function execute(User $actor, ?WorkOrder $order, int $customerId, int $serviceId, array $data): Asset
    {
        return $this->transaction->run(function () use ($actor, $order, $customerId, $serviceId, $data) {
            $gate = Gate::forUser($actor);
            $gate->authorize('create', Asset::class);
            if ($order) {
                $draft = WorkOrder::query()->lockForUpdate()->findOrFail($order->id);
                $gate->authorize('update', $draft);
                if ($draft->customer_id !== $customerId) {
                    throw ValidationException::withMessages(['customer_id' => 'Confira o cliente da OS antes de cadastrar.']);
                }
            } else {
                $gate->authorize('create', WorkOrder::class);
            }

            $service = Service::query()->where('active', true)->lockForUpdate()->find($serviceId);
            if (! $service || ! $service->acceptsAssetType((int) ($data['asset_type_id'] ?? 0))) {
                throw ValidationException::withMessages(['asset_type_id' => 'Confira o serviço e selecione um tipo compatível.']);
            }

            return $this->save->execute($actor, null, [
                'customer_id' => $customerId,
                'status' => AssetStatus::Active->value,
            ] + Arr::only($data, ['asset_type_id', 'name', 'tag', 'serial_number', 'manufacturer', 'model',
                'customer_location_id', 'location_detail', 'notes', 'confirm_duplicates']));
        });
    }
}
