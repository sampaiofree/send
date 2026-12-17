<?php

namespace Database\Factories;

use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Role> */
class RoleFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => 'Role '.Str::random(16), 'active' => true];
    }

    public function inactive(): static
    {
        return $this->state(['active' => false]);
    }
}
