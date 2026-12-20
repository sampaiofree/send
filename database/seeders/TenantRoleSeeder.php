<?php

namespace Database\Seeders;

use App\Enums\PermissionKey as Key;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Services\Authorization\AuthorizationTransaction;
use Illuminate\Database\Seeder;
use RuntimeException;

class TenantRoleSeeder extends Seeder
{
    /**
     * Trusted provisioning entry point, with an explicit authorized context.
     * Never assign roles to users or overwrite existing configured roles.
     */
    public function run(AuthorizationTransaction $transaction): void
    {
        $templates = [
            'Administrador da empresa' => Key::cases(),
            'Atendimento' => [Key::CustomerRequestsView, Key::CustomerRequestsManage],
            'Comercial' => [Key::CustomerRequestsView, Key::CustomerRequestsConvert, Key::CustomersManage, Key::ProposalsManage, Key::ProposalsShare, Key::ProposalsDeliveryHistory, Key::ProposalsRecordDecision, Key::WorkOrdersManage, Key::WorkOrdersRelease, Key::WorkOrdersReconcile],
            'Coordenador operacional' => [Key::WorkOrdersManage, Key::WorkOrdersRelease, Key::WorkOrdersRevise, Key::WorkOrdersAssign, Key::WorkOrdersReconcile, Key::WorkOrdersClose, Key::CustodyRecord],
            'Técnico' => [Key::AssetsManage, Key::ExecutionsRecord, Key::CustodyRecord, Key::CertificatesDraft],
            'Conferente' => [Key::CertificatesReview],
            'Signatário autorizado' => [Key::CertificatesApprove, Key::CertificatesPublish],
        ];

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
