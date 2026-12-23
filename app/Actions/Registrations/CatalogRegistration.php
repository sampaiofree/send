<?php

namespace App\Actions\Registrations;

use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\CustomerLocation;
use App\Models\CustomerLocationType;
use App\Models\SectorCatalog;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

final readonly class CatalogRegistration implements RegistrationContext
{
    /** @param class-string<Asset|Customer|Service> $host */
    public function __construct(
        private string $host,
        private ?int $recordId = null,
        private ?RegistrationContext $origin = null,
        private ?int $fixedCustomerId = null,
        private ?int $fixedServiceId = null,
    ) {}

    public function authorize(User $actor, string $model, ?int $customerId = null, ?int $serviceId = null): void
    {
        $allowed = match ($this->host) {
            Asset::class => [Customer::class, AssetType::class, CustomerLocation::class, SectorCatalog::class],
            Service::class => [ServiceCategory::class, AssetType::class],
            Customer::class => [CustomerLocationType::class],
        };
        throw_unless(in_array($model, $allowed, true), AuthorizationException::class);

        // A nested drawer must still be authorized by the document that opened it.
        $this->origin?->authorize($actor, $this->host === Customer::class ? CustomerLocation::class : $this->host, $this->fixedCustomerId, $this->fixedServiceId);
        $gate = Gate::forUser($actor);
        if ($this->recordId !== null) {
            $record = $this->host::query()->lockForUpdate()->findOrFail($this->recordId);
            $gate->authorize('update', $record);
        } else {
            $gate->authorize('create', $this->host);
        }

        if ($this->host === Asset::class) {
            $fixed = $this->fixedCustomerId ?? $record->customer_id ?? null;
            throw_if($fixed !== null && ($model === Customer::class || ($customerId !== null && $customerId !== $fixed)), AuthorizationException::class);
            throw_if($model === AssetType::class && $serviceId !== $this->fixedServiceId, AuthorizationException::class);
        }
    }
}
