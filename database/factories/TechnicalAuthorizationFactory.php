<?php

namespace Database\Factories;

use App\Enums\TechnicalClassification;
use App\Models\Service;
use App\Models\TechnicalAuthorization;
use App\Models\TenantMembership;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TechnicalAuthorization> */
class TechnicalAuthorizationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_user_id' => fn () => app(TenantContext::class)->membership()->id,
            'service_id' => Service::factory(),
            'classification' => TechnicalClassification::NonAccredited,
            'valid_from' => fn () => now(app(TenantContext::class)->tenant()->timezone)->subDay()->toDateString(),
            'valid_until' => fn () => now(app(TenantContext::class)->tenant()->timezone)->addDay()->toDateString(),
            'granted_by_membership_id' => fn () => TenantMembership::factory()->for(app(TenantContext::class)->tenant())->create()->id,
        ];
    }

    public function expired(): static
    {
        return $this->state([
            'valid_from' => fn () => now(app(TenantContext::class)->tenant()->timezone)->subYear()->toDateString(),
            'valid_until' => fn () => now(app(TenantContext::class)->tenant()->timezone)->subDay()->toDateString(),
        ]);
    }

    public function revoked(): static
    {
        return $this->state(['revoked_at' => now()]);
    }
}
