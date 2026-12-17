<?php

namespace Database\Factories;

use App\Enums\PermissionKey;
use App\Models\Permission;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Permission> */
class PermissionFactory extends Factory
{
    public function definition(): array
    {
        return ['key' => fake()->unique()->randomElement(PermissionKey::cases())->value];
    }

    public function forKey(PermissionKey $key): static
    {
        return $this->state(['key' => $key->value]);
    }
}
