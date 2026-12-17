<?php

namespace App\Console\Commands;

use App\Enums\PermissionKey;
use App\Enums\TenantStatus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class PrepareUiPreview extends Command
{
    protected $signature = 'send:preview';

    protected $description = 'Prepare exclusively the local fictitious visual demonstration';

    public function handle(TenantContext $context): int
    {
        if (! app()->environment('local') || ! config('ui.preview_enabled')
            || DB::connection()->getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'send_dev'
            || DB::connection()->getConfig('host') !== '127.0.0.1'
            || (int) DB::connection()->getConfig('port') !== 3307
            || DB::connection()->getConfig('username') !== 'send_dev'
            || DB::selectOne('SELECT DATABASE() AS name')->name !== 'send_dev') {
            $this->error('A demonstração exige o ambiente local, UI_PREVIEW_ENABLED=true e a base send_dev.');

            return self::FAILURE;
        }

        $email = 'ui-preview@send.test';
        $name = 'Marina Costa (Demonstração)';
        $password = $this->secret('Defina uma senha exclusiva para a conta fictícia (mínimo 12 caracteres)');
        $validator = Validator::make(['password' => $password], ['password' => ['required', Password::min(12)]]);

        if ($validator->fails()) {
            $this->error('A senha deve ter pelo menos 12 caracteres.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($email, $name, $password, $context) {
            $user = User::query()->where('email', $email)->first();

            if ($user && ($user->name !== $name || $user->is_platform_admin || $user->disabled_at !== null
                || $user->memberships()->whereHas('tenant', fn ($query) => $query->whereNotIn('slug', ['ui-preview-atlas', 'ui-preview-norte']))->exists())) {
                throw new \RuntimeException('A conta existente não corresponde à identidade fictícia da demonstração.');
            }

            if (! $user) {
                $user = User::create(['name' => $name, 'email' => $email, 'password' => $password]);
            } else {
                $user->update(['password' => $password]);
            }

            $this->callSilent('db:seed', ['--class' => PermissionSeeder::class, '--force' => true]);

            foreach ([
                'ui-preview-atlas' => ['Atlas Metrologia (Demo)', [PermissionKey::CompanyManage, PermissionKey::UsersManage]],
                'ui-preview-norte' => ['Norte Laboratório (Demo)', [PermissionKey::CompanyManage]],
            ] as $slug => [$tenantName, $permissions]) {
                $tenant = Tenant::query()->firstOrCreate(['slug' => $slug], [
                    'legal_name' => $tenantName, 'timezone' => 'America/Sao_Paulo',
                    'status' => TenantStatus::Active,
                ]);

                if ($tenant->legal_name !== $tenantName) {
                    throw new \RuntimeException('O slug reservado já pertence a outra empresa.');
                }

                $membership = TenantMembership::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();

                if (! $membership) {
                    $membership = new TenantMembership(['joined_at' => now()]);
                    $membership->tenant()->associate($tenant);
                    $membership->user()->associate($user);
                    $membership->save();
                }

                $context->clear();
                try {
                    $context->activate($user, $tenant);
                    $role = Role::query()->firstOrCreate(['name' => 'Homologação visual']);

                    foreach ($permissions as $permission) {
                        RolePermission::query()->firstOrCreate([
                            'role_id' => $role->id,
                            'permission_id' => Permission::query()->where('key', $permission->value)->firstOrFail()->id,
                        ]);
                    }

                    TenantUserRole::query()->firstOrCreate(['tenant_user_id' => $membership->id, 'role_id' => $role->id]);
                } finally {
                    $context->clear();
                }
            }
        });

        $this->info('Demonstração preparada. Use '.$email.' e a senha definida em /app/login.');

        return self::SUCCESS;
    }
}
