<?php

namespace Database\Seeders;

use App\Actions\Authorization\ImportRoleTemplates;
use App\Enums\PermissionKey as Key;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Services\Authorization\AuthorizationTransaction;
use Illuminate\Database\Seeder;
use RuntimeException;

class TenantRoleSeeder extends Seeder
{
    /** Preserve the original templates for pending legacy invitations. */
    public function run(AuthorizationTransaction $transaction): void
    {
        $this->seedTemplates($transaction, [
            'Administrativo' => [Key::CompanyManage, Key::UsersManage, Key::RolesManage, Key::RolesAssign, Key::AuditView],
            'Comercial' => ImportRoleTemplates::COMMERCIAL,
            'Técnico' => [Key::AssetsManage, Key::ExecutionsRecord, Key::CustodyRecord, Key::CertificatesDraft],
        ]);
    }

    private function seedTemplates(AuthorizationTransaction $transaction, array $templates): void
    {
        $transaction->run(function () use ($templates) {
            $catalog = Permission::query()->pluck('id', 'key');

            foreach ($templates as $name => $keys) {
                $role = Role::query()->firstOrCreate(['name' => $name]);

                if (! $role->wasRecentlyCreated) {
                    continue;
                }

                foreach ($keys as $key) {
                    $permissionId = $catalog->get($key->value);

                    if ($permissionId === null) {
                        throw new RuntimeException('Permission catalog has not been seeded.');
                    }

                    RolePermission::query()->create(['role_id' => $role->id, 'permission_id' => $permissionId]);
                }
            }
        });
    }
}
