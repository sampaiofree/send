<?php

namespace App\Actions\Custody;

use App\Actions\Registrations\RegistrationContext;
use App\Models\Asset;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class CustodyRegistration implements RegistrationContext
{
    public function __construct(private int $orderId) {}

    public function authorize(User $actor, string $model, ?int $customerId = null, ?int $serviceId = null): void
    {
        $order = WorkOrder::query()->lockForUpdate()->findOrFail($this->orderId);
        Gate::forUser($actor)->authorize('recordCustody', $order);
        if ($model !== Asset::class || $customerId !== $order->customer_id) {
            throw ValidationException::withMessages(['customer_id' => 'O equipamento deve pertencer ao cliente da OS.']);
        }
    }
}
