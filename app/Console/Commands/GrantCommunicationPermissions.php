<?php

namespace App\Console\Commands;

use App\Enums\PermissionKey as Key;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\TenantMembership;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Illuminate\Console\Command;

final class GrantCommunicationPermissions extends Command
{
    protected $signature = 'send:grant-communications {tenant} {membership} {role}';

    protected $description = 'Atualiza um administrador empresarial identificado por mapa explícito de empresa, vínculo e papel';

    public function handle(TenantContext $context, AuthorizationTransaction $transaction, ActivityRecorder $audit): int
    {
        $member = TenantMembership::whereHas('tenant', fn ($q) => $q->where('slug', $this->argument('tenant')))->findOrFail($this->argument('membership'));
        try {
            $context->activate($member->user, $member->tenant);

            return $transaction->run(function () use ($member, $audit) {
                $role = Role::query()->where('active', true)->whereHas('membershipAssignments', fn ($q) => $q->where('tenant_user_id', $member->id))->findOrFail($this->argument('role'));
                $required = [Key::CompanyManage, Key::RolesManage, Key::RolesAssign, Key::UsersManage, Key::ProposalsManage];
                $keys = $role->permissionAssignments()->with('permission')->get()->pluck('permission.key')->all();
                if (array_diff(array_column($required, 'value'), $keys)) {
                    $this->error('O papel não possui as capacidades administrativas necessárias.');

                    return self::FAILURE;
                }
                app(PermissionSeeder::class)->run();
                $ids = Permission::whereIn('key', [Key::MessageTemplatesManage->value, Key::ProposalsShare->value, Key::ProposalsDeliveryHistory->value])->pluck('id');
                $added = [];
                foreach ($ids as $id) {
                    if (RolePermission::firstOrCreate(['role_id' => $role->id, 'permission_id' => $id])->wasRecentlyCreated) {
                        $added[] = $id;
                    }
                }
                if ($added) {
                    $audit->current($member->user, 'role.communications_provisioned', 'role', $role->id, context: ['permission_ids' => $added, 'source' => 'cli']);
                }
                $this->info(count($added).' permissões acrescentadas.');

                return self::SUCCESS;
            });
        } finally {
            $context->clear();
        }
    }
}
