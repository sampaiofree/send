<?php

namespace App\Actions\Certificates;

use App\Actions\Registrations\RegistrationContext;
use App\Models\Asset;
use App\Models\Certificate;
use App\Models\CustomerLocation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

final readonly class ArchiveRegistration implements RegistrationContext
{
    public function __construct(private ?int $customerId = null) {}

    public function authorize(User $actor, string $model, ?int $customerId = null, ?int $serviceId = null): void
    {
        Gate::forUser($actor)->authorize('importExisting', Certificate::class);
        // The asset form authorizes its nested options through CatalogRegistration.
        throw_unless(in_array($model, [Asset::class, CustomerLocation::class], true) && $serviceId === null && $customerId
            && ($this->customerId === null || $customerId === $this->customerId), AuthorizationException::class);
    }
}
