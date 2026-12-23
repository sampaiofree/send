<?php

namespace App\Console\Commands;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Actions\Numbering\SaveDocumentSequence;
use App\Actions\Services\SaveService;
use App\Actions\Services\SaveServiceCategory;
use App\Enums\DocumentType;
use App\Enums\PermissionKey;
use App\Enums\TenantStatus;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\DocumentSequence;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Models\User;
use App\Services\AssetTypes\SpecificationValidator;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class PrepareUiPreview extends Command
{
    protected $signature = 'send:preview {--communications : Habilitar compartilhamento no Atlas existente} {--work-orders : Habilitar OS fictícias no Atlas existente} {--customers : Atualizar apenas a demonstração de clientes do Atlas existente} {--asset-types : Preparar tipos técnicos fictícios no Atlas existente} {--assets : Preparar equipamentos fictícios no Atlas existente} {--services : Preparar serviços fictícios no Atlas existente} {--numbering : Preparar sequências de numeração fictícias no Atlas existente}';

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
        if ($this->option('communications') || $this->option('work-orders') || $this->option('customers') || $this->option('asset-types') || $this->option('assets') || $this->option('services') || $this->option('numbering')) {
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
                'ui-preview-atlas' => ['Atlas Metrologia (Demo)', [PermissionKey::CompanyManage, PermissionKey::LocationCatalogManage, PermissionKey::SectorCreate, PermissionKey::UsersManage, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::AssetsManage, PermissionKey::ServicesManage, PermissionKey::NumberingManage, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert, PermissionKey::ProposalsManage, PermissionKey::ProposalsShare, PermissionKey::ProposalsDeliveryHistory, PermissionKey::MessageTemplatesManage, PermissionKey::ProposalsRecordDecision, PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease, PermissionKey::WorkOrdersRevise, PermissionKey::WorkOrdersReconcile, PermissionKey::WorkOrdersClose, PermissionKey::WorkOrdersAssign, PermissionKey::ExecutionsRecord, PermissionKey::AuditView, PermissionKey::CustodyRecord, PermissionKey::CertificatesDraft, PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove, PermissionKey::CertificatesPublish]],
                'ui-preview-norte' => ['Norte Laboratório (Demo)', [PermissionKey::CompanyManage, PermissionKey::LocationCatalogManage, PermissionKey::SectorCreate]],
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
                        $this->seedAssets($user);
                        $this->seedServices($user);
                        $this->seedNumbering($user);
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

                if ($this->option('communications')) {
                    app(PermissionSeeder::class)->run();
                    foreach ([PermissionKey::ProposalsShare, PermissionKey::ProposalsDeliveryHistory, PermissionKey::MessageTemplatesManage] as $key) {
                        RolePermission::firstOrCreate(['role_id' => $role->id, 'permission_id' => Permission::where('key', $key->value)->firstOrFail()->id]);
                    }

                    return;
                }
                if ($this->option('work-orders')) {
                    foreach ([PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease, PermissionKey::WorkOrdersRevise, PermissionKey::WorkOrdersReconcile, PermissionKey::WorkOrdersClose, PermissionKey::WorkOrdersAssign, PermissionKey::ExecutionsRecord, PermissionKey::AuditView, PermissionKey::CustodyRecord, PermissionKey::CertificatesDraft, PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove, PermissionKey::CertificatesPublish] as $key) {
                        RolePermission::query()->firstOrCreate(['role_id' => $role->id, 'permission_id' => Permission::query()->where('key', $key->value)->firstOrFail()->id]);
                    }

                    return;
                }

                RolePermission::query()->firstOrCreate([
                    'role_id' => $role->id,
                    'permission_id' => Permission::query()->where('key', (match (true) {
                        $this->option('numbering') => PermissionKey::NumberingManage,
                        $this->option('services') => PermissionKey::ServicesManage,
                        $this->option('assets') => PermissionKey::AssetsManage,
                        $this->option('asset-types') => PermissionKey::AssetTypesManage,
                        default => PermissionKey::CustomersManage,
                    })->value)->firstOrFail()->id,
                ]);

                if ($this->option('numbering')) {
                    $this->seedNumbering($user);
                } elseif ($this->option('services')) {
                    $this->seedServices($user);
                } elseif ($this->option('assets')) {
                    $this->seedAssets($user);
                } elseif ($this->option('asset-types')) {
                    $this->seedAssetTypes($user);
                } else {
                    $this->seedCustomers($user);
                }
            });
        } finally {
            $context->clear();
        }

        $this->info(match (true) {
            $this->option('communications') => 'Compartilhamento disponível nas propostas do Atlas.',
            $this->option('work-orders') => 'Ordens disponíveis em /app/ui-preview-atlas/work-orders.',
            $this->option('numbering') => 'Sequências fictícias disponíveis em /app/ui-preview-atlas/settings/numbering.',
            $this->option('services') => 'Serviços disponíveis em /app/ui-preview-atlas/settings/services.',
            $this->option('assets') => 'Equipamentos disponíveis em /app/ui-preview-atlas/assets.',
            $this->option('asset-types') => 'Tipos disponíveis em /app/ui-preview-atlas/settings/asset-types.',
            default => 'Clientes disponíveis no Atlas. Acesse /app/ui-preview-atlas/customers.',
        });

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

    private function seedAssets(User $actor): void
    {
        $samples = [
            ['Manômetro de linha (Demo)', 'Manômetro (Demo)', 'Atlas Equipamentos (Demo)', 'MP-101', 'SN-8451', 'active', ['Faixa inicial' => '0.00', 'Faixa final' => '100.00', 'Resolução' => '0.01', 'Unidade' => 'bar']],
            ['Manômetro de bancada (Demo)', 'Manômetro (Demo)', 'Atlas Equipamentos (Demo)', 'MP-102', 'SN-8452', 'out_of_service', ['Faixa inicial' => '0', 'Faixa final' => '60', 'Unidade' => 'bar']],
            ['Termômetro digital (Demo)', 'Termômetro (Demo)', 'Brisa Naval (Demo)', null, null, 'active', ['Faixa de medição' => '-20 a 120 °C', 'Sensor' => 'RTD', 'Digital' => true, 'Data de fabricação' => '2026-01-15']],
            ['Balança de precisão (Demo)', 'Balança (Demo)', 'Caminho Industrial (Demo)', 'BL-021', null, 'inactive', ['Capacidade' => '30.000', 'Número de divisões' => '3000', 'Classe' => 'III']],
        ];

        foreach ($samples as [$name, $typeName, $customerName, $tag, $serial, $status, $values]) {
            $customer = Customer::query()->where('legal_name', $customerName)->where('active', true)->first();
            $type = AssetType::query()->where('name', $typeName)->where('active', true)->first();
            if (! $customer || ! $type || Asset::query()->where('name', $name)->exists()) {
                continue;
            }

            $specifications = [];
            foreach ($type->currentVersion->schema['fields'] as $field) {
                if (array_key_exists($field['label'], $values)) {
                    $specifications[$field['key']] = $values[$field['label']];
                }
            }
            // The demo schemas may have been edited during homologation.
            try {
                app(SpecificationValidator::class)->values($type->currentVersion->schema, $specifications, requireComplete: false);
            } catch (ValidationException) {
                $this->warn('Campos técnicos modificados. Amostra preservada: '.$name);

                continue;
            }

            app(SaveAsset::class)->execute($actor, null, [
                'customer_id' => $customer->id,
                'customer_location_id' => $customer->locations()->where('active', true)->first()?->id,
                'asset_type_id' => $type->id,
                'asset_type_version_id' => $type->current_version_id,
                'name' => $name,
                'tag' => $tag,
                'serial_number' => $serial,
                'manufacturer' => 'Fabricante Fictício',
                'model' => 'Demonstração',
                'location_detail' => 'Área de instrumentação',
                'specifications' => $specifications,
                'status' => $status,
                'notes' => 'Dados fictícios para homologação da DEV-011.',
                'confirm_duplicates' => true,
            ]);
        }
    }

    private function seedServices(User $actor): void
    {
        $categories = [];
        foreach (['Calibração (Demo)', 'Inspeção (Demo)', 'Consultoria (Demo)'] as $name) {
            $categories[$name] = ServiceCategory::query()->where('name', $name)->first()
                ?? app(SaveServiceCategory::class)->execute($actor, null, ['name' => $name, 'active' => true]);
        }

        $samples = [
            ['Calibração de pressão (Demo)', 'Calibração (Demo)', ['Manômetro (Demo)'], 'laboratory', ['accredited' => '180.00', 'non_accredited' => '150.00'], 'accredited', true, true],
            ['Calibração de temperatura (Demo)', 'Calibração (Demo)', ['Termômetro (Demo)'], 'both', ['accredited' => '280.00', 'non_accredited' => '220.50'], 'non_accredited', true, true],
            ['Inspeção de instrumentos (Demo)', 'Inspeção (Demo)', ['Manômetro (Demo)', 'Termômetro (Demo)', 'Balança (Demo)'], 'field', ['non_accredited' => '150.00'], 'non_accredited', true, true],
            ['Avaliação técnica (Demo)', 'Inspeção (Demo)', [], 'both', [], null, true, false],
            ['Consultoria técnica (Demo)', 'Consultoria (Demo)', [], 'field', ['not_applicable' => '350.00'], 'not_applicable', false, true],
        ];

        foreach ($samples as [$name, $categoryName, $typeNames, $mode, $prices, $classification, $requiresAsset, $active]) {
            $category = $categories[$categoryName];
            $ids = AssetType::query()->whereIn('name', $typeNames)->where('active', true)->pluck('id')->all();
            if (! $category->active || count($ids) !== count($typeNames) || Service::query()->where('name', $name)->exists()) {
                continue;
            }
            app(SaveService::class)->execute($actor, null, [
                'name' => $name, 'service_category_id' => $category->id,
                'commercial_description' => 'Dados fictícios para homologação da DEV-012.',
                'prices' => $prices, 'billing_unit' => $requiresAsset ? 'unidade' : 'hora',
                'execution_modes' => $mode, 'compatibility_mode' => $ids === [] ? 'all' : 'specific',
                'asset_type_ids' => $ids, 'default_classification' => $classification,
                'requires_asset' => $requiresAsset, 'requires_document' => $requiresAsset,
                'requires_technical_approval' => $requiresAsset, 'active' => $active,
                'document_kinds' => $requiresAsset ? array_fill_keys(['accredited', 'non_accredited', 'not_applicable'], 'certificate') : [],
            ]);
        }
    }

    private function seedNumbering(User $actor): void
    {
        $examples = [
            ['certificate', 'demo-acreditado', 'DEMO-CA-', '', 'yyyy', true, 5, 120, true],
            ['certificate', 'demo-nao-acreditado', 'DEMO-CN-', '', 'yyyy', true, 5, 45, true],
            ['proposal', 'demo-proposta', 'DEMO-P-', '', 'yy', true, 4, 10, true],
            ['work_order', 'demo-os', 'DEMO-OS-', '', 'none', false, 5, 300, true],
        ];

        foreach ($examples as [$type, $key, $prefix, $suffix, $year, $reset, $padding, $initial, $active]) {
            if (DocumentSequence::query()->where('document_type', $type)->where('series_key', $key)->exists()) {
                continue;
            }
            app(SaveDocumentSequence::class)->execute($actor, null, [
                'document_type' => $type,
                'series_key' => $key,
                'prefix' => $prefix,
                'suffix' => $suffix,
                'year_format' => $year,
                'reset_annually' => $reset,
                'padding' => $padding,
                'initial_counter' => $initial,
                'active' => $active,
            ]);
        }

        foreach ([
            'proposal' => ['default' => 'demo-proposta'],
            'work_order' => ['default' => 'demo-os'],
            'certificate' => ['accredited' => 'demo-acreditado', 'non_accredited' => 'demo-nao-acreditado'],
        ] as $type => $keys) {
            $existing = DocumentSequence::query()->where('document_type', $type)->get();
            if ($existing->whereNotNull('issuance_scope')->isNotEmpty()) {
                continue;
            }
            $bindings = [];
            foreach ($keys as $scope => $key) {
                $sequence = $existing->firstWhere('series_key', $key);
                if (! $sequence?->active) {
                    continue 2;
                }
                $bindings[$scope] = $sequence->id;
            }
            app(ConfigureDocumentNumbering::class)->execute($actor, DocumentType::from($type), ['split' => count($keys) === 2], $bindings);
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
