<?php

namespace App\Actions\Executions;

use App\Actions\Registrations\RegistrationContext;
use App\Models\Asset;
use App\Models\CustomerLocation;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class ExecutionRegistration implements RegistrationContext
{
    public function __construct(private WorkOrder $order) {}

    public function authorize(User $actor, string $model, ?int $customerId = null, ?int $serviceId = null): void
    {
        $order = WorkOrder::query()->lockForUpdate()->findOrFail($this->order->id);
        Gate::forUser($actor)->authorize('recordExecution', $order);
        if (! in_array($model, [Asset::class, CustomerLocation::class], true) || $customerId !== $order->customer_id) {
            throw ValidationException::withMessages(['customer_id' => 'O cadastro deve pertencer ao cliente desta OS.']);
        }
    }
}
