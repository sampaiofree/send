<?php

namespace Tests\Feature\Platform;

use App\Actions\Company\UpdateCompanySettings;
use App\Actions\Platform\ChangeTenantStatus;
use App\Actions\Platform\SaveTenant;
use App\Enums\PermissionKey;
use App\Enums\TenantStatus;
use App\Filament\Admin\Resources\TenantResource\Pages\ListTenants;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\TenantMembership;
use App\Models\TenantSetting;
use App\Models\TenantUserRole;
use App\Models\User;
use App\Services\Platform\AdministratorInvitationDelivery;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PlatformAdministrationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_platform_panel_requires_platform_identity_and_separate_guard(): void
    {
        $ordinary = TenantMembership::factory()->create()->user;
        $platform = User::factory()->platformAdmin()->create();
        $this->actingAs($ordinary, 'web');
        $this->get('/admin/empresas')->assertRedirect('/admin/login');

        $this->actingAs($ordinary, 'platform')->get('/admin/empresas')->assertForbidden();
        $this->actingAs($platform, 'platform')->get('/admin/empresas')->assertOk()->assertSee('Gerencie as empresas');

        $this->assertFalse($platform->canAccessPanel(Filament::getPanel('app')));
        $this->assertFalse($platform->hasPermission(PermissionKey::CompanyManage));
    }

    public function test_platform_crud_activation_and_deactivation_are_audited_without_operational_access(): void
    {
        $actor = User::factory()->platformAdmin()->create();
        $save = app(SaveTenant::class);
        $tenant = $save->create($actor, [
            'owner_name' => 'Ana', 'owner_email' => 'ana@example.test',
            'slug' => 'empresa-exemplo', 'legal_name' => 'Empresa Exemplo', 'timezone' => 'America/Sao_Paulo',
            'tax_id' => '12.345.678/0001-95', 'status' => 'inactive',
        ])['tenant'];

        $this->assertSame('12345678000195', $tenant->tax_id);
        $this->assertSame(TenantStatus::Active, $tenant->status);
        $this->assertFalse($actor->canAccessTenant($tenant));
        $this->assertDatabaseHas('activity_logs', ['tenant_id' => $tenant->id, 'action' => 'tenant.created', 'actor_user_id' => $actor->id]);

        $save->execute($actor, $tenant, ['legal_name' => '  Empresa Renomeada', 'timezone' => 'America/Sao_Paulo', 'slug' => 'adulterado']);
        $this->assertSame('Empresa Renomeada', $tenant->fresh()->legal_name);
        $this->assertSame('empresa-exemplo', $tenant->fresh()->slug);

        $membership = TenantMembership::factory()->for($tenant)->create();
        $change = app(ChangeTenantStatus::class);
        $change->execute($actor, $tenant, TenantStatus::Inactive, 'Suspensão administrativa');
        $this->assertFalse($membership->user->canAccessTenant($tenant));
        $this->assertDatabaseHas('tenant_user', ['id' => $membership->id, 'status' => 'active']);

        $change->execute($actor, $tenant, TenantStatus::Active, 'Reativação autorizada');
        $this->assertTrue($membership->user->canAccessTenant($tenant));
        $this->assertSame(2, ActivityLog::query()->where('tenant_id', $tenant->id)->where('action', 'tenant.status_changed')->count());
    }

    public function test_tenant_user_cannot_manage_platform_and_platform_context_cannot_edit_business_settings(): void
    {
        $membership = TenantMembership::factory()->create();
        $actor = $membership->user;
        $platform = User::factory()->platformAdmin()->create();

        try {
            app(SaveTenant::class)->execute($actor, $membership->tenant, ['legal_name' => 'Alteração', 'timezone' => 'UTC']);
            $this->fail('Tenant user obtained platform authority.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $this->expectException(AuthorizationException::class);
        app(UpdateCompanySettings::class)->execute($platform, ['legal_name' => 'Alteração', 'timezone' => 'UTC']);
    }

    public function test_company_settings_are_scoped_to_active_tenant_and_audited(): void
    {
        $first = TenantMembership::factory()->create();
        $second = TenantMembership::factory()->create();
        $this->seed(PermissionSeeder::class);
        $context = app(TenantContext::class);
        $context->activate($first->user, $first->tenant);
        $role = Role::factory()->create();
        RolePermission::query()->create(['role_id' => $role->id, 'permission_id' => Permission::query()->where('key', PermissionKey::CompanyManage->value)->value('id')]);
        TenantUserRole::query()->create(['tenant_user_id' => $first->id, 'role_id' => $role->id]);

        $settings = app(UpdateCompanySettings::class)->execute($first->user, [
            'tenant_id' => $second->tenant_id,
            'legal_name' => 'Perfil atualizado', 'state_registration' => '  001.234.567.890 ', 'website' => 'empresa.example', 'timezone' => 'America/Sao_Paulo',
            'address' => ['city' => 'São Paulo', 'state' => 'SP'],
            'accreditation_profile' => ['responsible_name' => 'Responsável fictício'],
            'document_defaults' => ['footer' => 'Rodapé fictício'],
        ]);

        $this->assertSame($first->tenant_id, $settings->tenant_id);
        $this->assertSame('Perfil atualizado', $first->tenant->fresh()->legal_name);
        $this->assertSame('001.234.567.890', $first->tenant->fresh()->state_registration);
        $this->assertNull($second->tenant->fresh()->state_registration);
        $this->assertSame('https://empresa.example', $first->tenant->fresh()->website);
        $this->assertNull($second->tenant->fresh()->website);
        $this->assertDatabaseMissing('tenant_settings', ['tenant_id' => $second->tenant_id]);
        $this->assertDatabaseHas('activity_logs', ['tenant_id' => $first->tenant_id, 'actor_membership_id' => $first->id, 'action' => 'company.settings_updated']);
        $context->clear();
        $context->activate($second->user, $second->tenant);
        $this->assertNull(TenantSetting::query()->first());

        $this->expectException(AuthorizationException::class);
        app(UpdateCompanySettings::class)->execute($second->user, ['legal_name' => 'Indevido', 'timezone' => 'UTC']);
    }

    public function test_platform_history_and_company_settings_cannot_be_accessed_outside_their_boundaries(): void
    {
        $actor = User::factory()->platformAdmin()->create();
        $membership = TenantMembership::factory()->create();

        $this->actingAs($actor, 'platform')
            ->get('/admin/empresas/'.$membership->tenant->slug.'/historico')->assertOk();

        $this->actingAs($membership->user, 'platform')
            ->get('/admin/empresas/'.$membership->tenant->slug.'/historico')->assertForbidden();

        $this->actingAs($membership->user, 'web')
            ->get('/app/'.$membership->tenant->slug.'/settings/company')->assertForbidden();
    }

    public function test_saas_list_resolves_pending_ownership_once_without_an_operational_selector(): void
    {
        $member = TenantMembership::factory()->create();
        $actor = User::factory()->platformAdmin()->create();
        $this->actingAs($actor, 'platform');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->get('/admin/empresas')->assertOk()->assertDontSee('id="acting-mode"', false);
        $action = TestAction::make('defineOwner')->table($member->tenant);
        Livewire::test(ListTenants::class)->call('loadTable')->searchTable($member->tenant->slug)
            ->assertSee('Proprietário pendente')->assertActionVisible($action)
            ->callAction($action, data: ['membership_id' => $member->id, 'reason' => 'Início da gestão', 'current_password' => 'password'])
            ->assertHasNoActionErrors()->assertSee('Proprietário definido')->assertActionHidden($action);
        $this->assertSame($member->id, $member->tenant->fresh()->owner_membership_id);
    }

    public function test_saas_list_action_creates_tenant_using_backend_authorization(): void
    {
        $actor = User::factory()->platformAdmin()->create();
        $this->actingAs($actor, 'platform');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListTenants::class)->callAction('createTenant', data: [
            'owner_name' => 'Lia', 'owner_email' => 'lia@example.test',
            'slug' => 'empresa-painel', 'legal_name' => 'Empresa Painel', 'timezone' => 'America/Sao_Paulo',
            'tax_id' => '12.345.678/0001-90', 'phone' => '(11) 123', 'email' => 'nome@incompleto',
        ])->assertHasActionErrors(['tax_id', 'phone', 'email']);

        Livewire::test(ListTenants::class)->callAction('createTenant', data: [
            'owner_name' => "\u{00A0}  Lia", 'owner_email' => 'lia@example.test',
            'tax_id' => '12.ABC.345/01DE-35', 'phone' => '(11) 3333-4444',
            'slug' => 'empresa-painel', 'legal_name' => '  Empresa  Painel', 'trade_name' => "\t Painel", 'timezone' => 'America/Sao_Paulo',
            'state_registration' => '001.234-5', 'website' => 'https://empresa.example',
        ])->assertHasNoActionErrors()->assertDispatched('owner-credentials');

        $this->assertDatabaseHas('tenants', [
            'slug' => 'empresa-painel', 'legal_name' => 'Empresa  Painel', 'trade_name' => 'Painel',
            'tax_id' => '12ABC34501DE35', 'phone' => '1133334444',
            'state_registration' => '001.234-5', 'website' => 'https://empresa.example',
        ]);
        $this->assertDatabaseHas('users', ['name' => 'Lia', 'email' => 'lia@example.test']);
    }

    public function test_invite_delivery_refuses_log_transport(): void
    {
        config(['mail.default' => 'log']);
        $this->expectException(ValidationException::class);
        app(AdministratorInvitationDelivery::class)->ensureConfigured();
    }

    public function test_console_bootstrap_creates_only_one_platform_identity(): void
    {
        $this->artisan('send:bootstrap-platform-admin')
            ->expectsQuestion('Nome do administrador SaaS', 'Operador inicial')
            ->expectsQuestion('E-mail do administrador SaaS', 'bootstrap@example.test')
            ->expectsQuestion('Defina a senha (mínimo 12 caracteres)', 'exclusive-password-123')
            ->expectsQuestion('Confirme a senha', 'exclusive-password-123')
            ->assertSuccessful();

        $actor = User::query()->where('email', 'bootstrap@example.test')->sole();
        $this->assertTrue($actor->is_platform_admin);
        $this->assertSame(0, $actor->memberships()->count());
        $this->assertDatabaseHas('activity_logs', ['actor_user_id' => $actor->id, 'tenant_id' => null]);
        $this->artisan('send:bootstrap-platform-admin')->assertFailed();
    }

    public function test_audit_log_rejects_ordinary_application_mutations(): void
    {
        $actor = User::factory()->platformAdmin()->create();
        $tenant = app(SaveTenant::class)->create($actor, ['slug' => 'auditavel', 'legal_name' => 'Auditável', 'timezone' => 'UTC', 'owner_name' => 'Bia', 'owner_email' => 'bia@example.test'])['tenant'];
        $id = ActivityLog::query()->where('tenant_id', $tenant->id)->value('id');
        foreach ([
            fn () => ActivityLog::query()->where('id', $id)->update(['action' => 'forged']),
            fn () => ActivityLog::query()->where('id', $id)->delete(),
        ] as $mutation) {
            try {
                $mutation();
                $this->fail('MySQL accepted an audit mutation.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertDatabaseHas('activity_logs', ['id' => $id, 'action' => 'tenant.created']);
    }
}
