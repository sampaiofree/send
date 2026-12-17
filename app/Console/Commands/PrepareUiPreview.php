<?php

namespace App\Console\Commands;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Customers\ManageCustomers;
use App\Enums\PermissionKey;
use App\Enums\TenantStatus;
use App\Models\AssetType;
use App\Models\Customer;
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
    protected $signature = 'send:preview {--customers : Atualizar apenas a demonstração de clientes do Atlas existente} {--asset-types : Preparar tipos técnicos fictícios no Atlas existente}';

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
        if ($this->option('customers') || $this->option('asset-types')) {
            return $this->refreshAtlasDemo($context, $email, $name);
        }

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
                'ui-preview-atlas' => ['Atlas Metrologia (Demo)', [PermissionKey::CompanyManage, PermissionKey::UsersManage, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage]],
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
                    if ($slug === 'ui-preview-atlas') {
                        $this->seedCustomers($user);
                        $this->seedAssetTypes($user);
                    }
                } finally {
                    $context->clear();
                }
            }
        });

        $this->info('Demonstração preparada. Use '.$email.' e a senha definida em /app/login.');

        return self::SUCCESS;
    }

    private function refreshAtlasDemo(TenantContext $context, string $email, string $name): int
    {
        $user = User::query()->where('email', $email)->firstOrFail();
        $tenant = Tenant::query()->where('slug', 'ui-preview-atlas')->firstOrFail();

        if ($user->name !== $name || $user->is_platform_admin || $user->disabled_at !== null
            || $tenant->legal_name !== 'Atlas Metrologia (Demo)'
            || $user->memberships()->whereHas('tenant', fn ($query) => $query->whereNotIn('slug', ['ui-preview-atlas', 'ui-preview-norte']))->exists()) {
            throw new \RuntimeException('A conta ou empresa existente não corresponde à demonstração fictícia.');
        }

        $context->activate($user, $tenant);
        try {
            DB::transaction(function () use ($context, $user) {
                $role = Role::query()->where('name', 'Homologação visual')->where('active', true)->firstOrFail();
                $assignment = TenantUserRole::query()->where('role_id', $role->id)->get();
                if ($assignment->count() !== 1 || $assignment->first()->tenant_user_id !== $context->membership()->id) {
                    throw new \RuntimeException('O papel de demonstração está atribuído a outro vínculo.');
                }

                RolePermission::query()->firstOrCreate([
                    'role_id' => $role->id,
                    'permission_id' => Permission::query()->where('key', ($this->option('asset-types') ? PermissionKey::AssetTypesManage : PermissionKey::CustomersManage)->value)->firstOrFail()->id,
                ]);

                if ($this->option('asset-types')) {
                    $this->seedAssetTypes($user);
                } else {
                    $this->seedCustomers($user);
                }
            });
        } finally {
            $context->clear();
        }

        $this->info($this->option('asset-types') ? 'Tipos disponíveis em /app/ui-preview-atlas/settings/asset-types.' : 'Clientes disponíveis no Atlas. Acesse /app/ui-preview-atlas/customers.');

        return self::SUCCESS;
    }

    private function seedAssetTypes(User $actor): void
    {
        $examples = [
            'Manômetro (Demo)' => [
                ['label' => 'Faixa inicial', 'type' => 'decimal', 'unit' => 'bar', 'required' => true],
                ['label' => 'Faixa final', 'type' => 'decimal', 'unit' => 'bar', 'required' => true],
                ['label' => 'Resolução', 'type' => 'decimal', 'unit' => 'bar', 'required' => false, 'min' => '0'],
                ['label' => 'Unidade', 'type' => 'select', 'required' => true, 'options' => ['bar', 'psi', 'MPa']],
            ],
            'Termômetro (Demo)' => [
                ['label' => 'Faixa de medição', 'type' => 'string', 'required' => true],
                ['label' => 'Sensor', 'type' => 'select', 'required' => true, 'options' => ['Termopar', 'RTD']],
                ['label' => 'Digital', 'type' => 'boolean', 'required' => false],
                ['label' => 'Data de fabricação', 'type' => 'date', 'required' => false],
            ],
            'Balança (Demo)' => [
                ['label' => 'Capacidade', 'type' => 'decimal', 'required' => true, 'unit' => 'kg', 'min' => '0'],
                ['label' => 'Número de divisões', 'type' => 'integer', 'required' => false, 'min' => '1'],
                ['label' => 'Classe', 'type' => 'select', 'required' => false, 'options' => ['I', 'II', 'III', 'IIII']],
            ],
        ];
        foreach ($examples as $name => $fields) {
            if (! AssetType::query()->where('name', $name)->exists()) {
                app(SaveAssetType::class)->execute($actor, null, [
                    'name' => $name,
                    'description' => 'Configuração fictícia para homologação da DEV-010.',
                    'active' => true,
                    'fields' => $fields,
                ]);
            }
        }
    }

    private function seedCustomers(User $actor): void
    {
        $manage = app(ManageCustomers::class);
        foreach ([
            ['Atlas Equipamentos (Demo)', 'company', '12.ABC.345/01DE-35', 'Niterói', 'RJ'],
            ['Brisa Naval (Demo)', 'company', '12.345.678/0001-95', 'Rio de Janeiro', 'RJ'],
            ['Caminho Industrial (Demo)', 'company', null, 'Macaé', 'RJ'],
            ['Daniel Fictício (Demo)', 'individual', '529.982.247-25', 'São Paulo', 'SP'],
            ['Estaleiro Farol (Demo)', 'company', null, 'Santos', 'SP'],
            ['Flora Serviços (Demo)', 'company', null, 'Vitória', 'ES'],
        ] as $index => [$name, $type, $taxId, $city, $state]) {
            $code = sprintf('DEMO-009-%02d', $index + 1);
            $phones = [['country' => 'BR', 'number' => '11912345678']];
            if ($index === 0) {
                $phones[] = ['country' => 'BR', 'number' => '2133334444'];
            }
            $existing = Customer::query()->where(fn ($query) => $query->where('internal_code', $code)->orWhere('legal_name', $name))->first();
            if ($existing) {
                // Replace only the original fictitious placeholder, preserving the legacy text.
                if ($existing->internal_code === $code && $existing->phone === '(00) 0000-0000'
                    && $existing->phones === null && $existing->notes === 'Dados fictícios para a homologação da DEV-009.') {
                    $manage->save($actor, $existing, $existing->only(['person_type', 'legal_name', 'trade_name', 'tax_id', 'email', 'notes']) + ['phones' => $phones]);
                }

                continue;
            }

            $data = [
                'person_type' => $type,
                'legal_name' => $name,
                'tax_id' => $taxId,
                'email' => 'contato'.($index + 1).'@example.test',
                'phones' => $phones,
                'notes' => 'Dados fictícios para a homologação da DEV-009.',
                'primary_address' => ['street' => 'Rua da Demonstração', 'number' => (string) (100 + $index), 'city' => $city, 'state' => $state, 'country' => 'Brasil'],
            ];

            if ($index === 0) {
                $data['trade_name'] = 'Atlas Equipamentos';
                $data['new_contacts'] = [
                    ['name' => 'Marina Exemplo', 'position' => 'Responsável comercial', 'email' => 'marina@example.test', 'phones' => $phones],
                    ['name' => 'Rafael Exemplo', 'position' => 'Solicitante técnico', 'email' => 'rafael@example.test'],
                ];
                $data['new_locations'] = [
                    ['name' => 'Unidade Operacional Norte', 'type' => 'site', 'address' => ['city' => 'Niterói', 'state' => 'RJ']],
                    ['name' => 'Embarcação Horizonte', 'type' => 'vessel'],
                    ['name' => 'Instalação de inspeção', 'type' => 'facility', 'address' => ['city' => 'Macaé', 'state' => 'RJ']],
                ];
            }

            $customer = $manage->save($actor, null, $data);
            if ($index === 5) {
                $manage->changeStatus($actor, $customer, false);
            }
        }
    }
}
