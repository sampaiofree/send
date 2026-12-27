<?php

namespace Database\Factories;

use App\Enums\MembershipStatus;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TenantMembership> */
class TenantMembershipFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'user_id' => User::factory(),
            'status' => MembershipStatus::Active,
            'joined_at' => now(),
        ];
    }

    public function withServiceApproval(): static
    {
        return $this->for(Tenant::factory()->state(['certificate_approval_mode' => 'service']));
    }

    public function inactive(): static
    {
        return $this->state(['status' => MembershipStatus::Inactive, 'disabled_at' => now()]);
    }
}
