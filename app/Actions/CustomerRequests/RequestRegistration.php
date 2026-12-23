<?php

namespace App\Actions\CustomerRequests;

use App\Actions\Registrations\RegistrationContext;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\Service;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

final readonly class RequestRegistration implements RegistrationContext
{
    public function __construct(private ?CustomerRequest $request) {}

    public function authorize(User $actor, string $model, ?int $customerId = null, ?int $serviceId = null): void
    {
        if (! $this->request) {
            Gate::forUser($actor)->authorize('create', CustomerRequest::class);

            return;
        }
        $request = CustomerRequest::query()->lockForUpdate()->findOrFail($this->request->id);
        $gate = Gate::forUser($actor);
        if ($model === Service::class) {
            // Only the service selector is also editable during commercial pricing.
            throw_unless($customerId === null && $gate->any(['update', 'convert'], $request), AuthorizationException::class);

            return;
        }
        $gate->authorize('update', $request);
        throw_if($model === Customer::class || $customerId !== $request->customer_id, AuthorizationException::class);
    }
}
