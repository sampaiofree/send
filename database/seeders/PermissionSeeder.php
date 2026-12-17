<?php

namespace Database\Seeders;

use App\Enums\PermissionKey;
use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PermissionKey::cases() as $permission) {
            Permission::query()->firstOrCreate(['key' => $permission->value]);
        }
    }
}
