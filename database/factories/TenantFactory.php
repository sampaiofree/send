<?php

namespace Database\Factories;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Tenant> */
class TenantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'slug' => 'empresa-'.Str::lower(Str::random(16)),
            'legal_name' => fake()->company(),
            'timezone' => 'America/Sao_Paulo',
            'status' => TenantStatus::Active,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['status' => TenantStatus::Inactive]);
    }
}
