<?php

namespace Tests\Feature\Platform;

use App\Actions\Authorization\ImportRoleTemplates;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Numbering\ConfigureServiceCaseNumbering;
use App\Actions\Numbering\ImportNumberingDefaults;
use App\Actions\Platform\ChangeTenantStatus;
use App\Actions\Platform\OwnerFirstAccess;
use App\Actions\Platform\SaveTenant;
use App\Enums\PermissionKey;
use App\Enums\TenantStatus;
use App\Filament\Admin\Resources\TenantResource\Pages\ListTenants;
use App\Filament\Pages\CompanyLogin;
use App\Models\ActivityLog;
use App\Models\Certificate;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Authorization\InitialPassword;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Portal\PortalAccess;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class DirectOwnerTest extends TestCase
{
    use DatabaseTransactions;

    private const DATA = [
        'slug' => 'empresa-inicial', 'legal_name' => 'Empresa inicial', 'timezone' => 'America/Sao_Paulo',
        'owner_email' => 'Proprietaria@Example.test', 'owner_name' => 'Ana Teste',
    ];

    private function createCompany(): array
    {
        $operator = User::factory()->platformAdmin()->create();
        $credentials = app(SaveTenant::class)->create($operator, self::DATA + ['tenant_id' => 77, 'owner_membership_id' => 44]);
        $this->assertEquals(NumberingDefaults::SERVICE_CASE, $credentials['tenant']->fresh()->service_case_format);

        return [$operator, $credentials['tenant'], User::whereEmail($credentials['email'])->sole(), $credentials['password']];
    }

    public function test_company_starts_empty_and_only_owner_has_full_access(): void
    {
        Mail::fake();
        [$operator, $tenant, $owner, $password] = $this->createCompany();
        Mail::assertNothingOutgoing();
        $member = $tenant->memberships()->sole();
        $this->assertSame($member->id, $tenant->owner_membership_id);
        $this->assertSame($owner->id, $member->user_id);
        $this->assertSame('proprietaria@example.test', $owner->email);
        $this->assertNull($owner->email_verified_at);
        $this->assertFalse($operator->canAccessTenant($tenant));
        $this->assertFalse($owner->canAccessTenant(Tenant::factory()->create()));
        $this->assertFalse($owner->is_platform_admin);
        foreach (['administrator_invites', 'legacy_customer_location_types', 'legacy_sector_catalog', 'customers', 'services', 'assets'] as $table) {
            $this->assertDatabaseMissing($table, ['tenant_id' => $tenant->id]);
        }
        $this->assertFalse(Auth::guard('web')->attempt(['email' => $owner->email, 'password' => $password]));
        $this->assertTrue(Hash::check($password, $owner->initial_password_hash));
        $this->assertStringNotContainsString($owner->initial_password_hash, $owner->toJson());
        $this->assertStringNotContainsString($password, ActivityLog::whereTenantId($tenant->id)->get()->toJson());
        $this->assertDatabaseHas('activity_logs', ['action' => 'tenant.owner_defined', 'tenant_id' => $tenant->id, 'actor_user_id' => $operator->id]);
        $context = app(TenantContext::class);
        $context->activate($owner, $tenant);
        $this->assertFalse($member->roleAssignments()->exists());
        $customer = app(ManageCustomers::class)->save($owner, null, [
            'person_type' => 'company', 'legal_name' => 'Cliente inicial',
            'primary_address' => ['city' => 'Vitória'],
            'new_locations' => [['type_name' => 'Unidade de inspeção', 'name' => 'Oficina Sul']],
        ]);
        $this->assertSame('Vitória', $customer->primaryLocation->address['city']);
        $this->assertSame($tenant->id, $customer->locations()->where('type_name', 'Unidade de inspeção')->sole()->tenant_id);
        $this->assertDatabaseMissing('legacy_customer_location_types', ['tenant_id' => $tenant->id]);
        $this->assertTrue(Gate::forUser($owner)->allows(PermissionKey::UsersManage->value));
        $this->assertFalse(Role::query()->exists());
        $this->assertSame(3, app(ImportRoleTemplates::class)->execute($owner));
        $this->assertSame(0, app(ImportRoleTemplates::class)->execute($owner));
        $this->assertFalse($member->roleAssignments()->exists());
        $this->assertEqualsCanonicalizing(['Atendimento', 'Comercial', 'Laboratório'], Role::pluck('name')->all());
        foreach (['Atendimento' => PermissionKey::CustomerRequestsManage, 'Comercial' => PermissionKey::ProposalsManage, 'Laboratório' => PermissionKey::ExecutionsRecord] as $name => $permission) {
            $role = Role::whereName($name)->sole();
            $context->activate($owner, $tenant, $role->id);
            $this->assertTrue(Gate::forUser($owner)->allows($permission->value));
            $this->assertFalse(Gate::forUser($owner)->allows(PermissionKey::UsersManage->value));
            $this->assertFalse(Gate::forUser($owner)->allows(PermissionKey::CertificatesApprove->value));
        }
        $context->clear();
    }

    public function test_operational_policies_for_a_standard_tenant_do_not_depend_on_the_environment(): void
    {
        [, $tenant, $owner] = $this->createCompany();
        $context = app(TenantContext::class);
        $context->activate($owner, $tenant);
        app(ImportRoleTemplates::class)->execute($owner);
        $this->app->instance('env', 'production');
        try {
            foreach ([ServiceCase::class, CustomerRequest::class, Proposal::class,
                WorkOrder::class, Certificate::class] as $model) {
                $this->assertTrue($owner->can('viewAny', $model), $model);
            }
            $this->assertTrue(PortalAccess::available($tenant));
            $context->activate($owner, $tenant, Role::whereName('Atendimento')->sole()->id);
            $this->assertTrue($owner->can('viewAny', ServiceCase::class));
            $this->assertFalse($owner->can('viewAny', Proposal::class));
            $this->assertFalse($owner->can('viewAny', Certificate::class));
        } finally {
            $this->app->instance('env', 'testing');
            $context->clear();
        }
    }

    public function test_first_case_is_number_one_and_retry_does_not_advance_the_counter(): void
    {
        [, $tenant, $owner] = $this->createCompany();
        app(TenantContext::class)->activate($owner, $tenant);
        config(['filesystems.private_disk' => 'private']);
        Storage::fake('private');
        $customer = app(ManageCustomers::class)->save($owner, null, ['person_type' => 'company', 'legal_name' => 'Oficina']);
        $requests = app(ManageCustomerRequests::class);
        $key = (string) Str::uuid();
        $input = ['customer_id' => $customer->id, 'items' => []];
        try {
            $requests->save($owner, $input, registrationKey: $key);
            $this->fail('Expected setup validation');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('setup', $failure->errors());
        }
        $this->assertDatabaseMissing('service_case_counters', ['tenant_id' => $tenant->id]);
        $tenant->fill([
            'tax_id' => '12345678000195', 'email' => 'contato@example.test', 'phone' => '1133334444',
            'address' => ['street' => 'Praça da Sé', 'number' => '1', 'district' => 'Sé', 'city' => 'São Paulo',
                'state' => 'SP', 'postal_code' => '01001000', 'country' => 'Brasil'],
        ])->save();
        Service::factory()->create(['requires_asset' => false, 'compatibility_mode' => 'all', 'active' => true]);
        $this->assertSame(3, app(ImportNumberingDefaults::class)->execute($owner));
        $this->assertSame(0, app(ImportNumberingDefaults::class)->execute($owner));
        $first = $requests->save($owner, $input, registrationKey: $key);
        $this->assertSame($first->id, $requests->save($owner, $input, registrationKey: $key)->id);
        $this->assertSame('1', ServiceCase::sole()->display_number);
        $this->assertFalse(app(ConfigureServiceCaseNumbering::class)->editable());
        $requests->save($owner, $input);
        $this->assertSame(['1', '2'], ServiceCase::orderBy('id')->pluck('display_number')->all());
    }

    public function test_login_requires_personal_password_and_then_uses_regular_authentication(): void
    {
        [$operator, $tenant, $owner, $temporary] = $this->createCompany();
        Filament::setCurrentPanel(Filament::getPanel('app'));
        $this->get('/app/login')->assertOk();
        $login = Livewire::test(CompanyLogin::class)
            ->fillForm(['email' => $owner->email, 'password' => $temporary])->call('authenticate')
            ->assertHasNoFormErrors()->assertSet('firstAccess', true)->assertSee('Crie sua senha pessoal')
            ->assertSee('Confirme a nova senha')->assertDontSee($temporary);
        $this->assertGuest('web');
        $login->fillForm(['password' => $temporary, 'password_confirmation' => $temporary])
            ->call('authenticate')->assertHasFormErrors(['password']);
        $login->fillForm(['password' => 'senha-pessoal-123', 'password_confirmation' => 'outra-senha-456'])
            ->call('authenticate')->assertHasFormErrors(['password_confirmation']);
        $login->fillForm(['password' => 'senha-pessoal-123', 'password_confirmation' => 'senha-pessoal-123'])
            ->call('authenticate')->assertHasNoFormErrors()->assertRedirect();
        $this->assertAuthenticatedAs($owner, 'web');
        $this->get('/app/'.$tenant->slug)->assertOk()->assertSee('Visão geral')->assertSee('Atendimentos')->assertSee('Certificados');
        $this->assertNull($owner->refresh()->initial_password_hash);
        $this->assertNull($owner->initial_password_expires_at);
        $this->assertTrue(Hash::check('senha-pessoal-123', $owner->password));
        $this->assertFalse(Hash::check($temporary, $owner->password));
        $this->assertDatabaseHas('activity_logs', ['tenant_id' => $tenant->id, 'action' => 'tenant.first_access_completed']);
        $this->expectException(AuthorizationException::class);
        app(OwnerFirstAccess::class)->reissue($operator, $tenant);
    }

    public function test_replacement_blocks_previous_challenge_and_expired_or_disabled_credentials(): void
    {
        [$operator, $tenant, $owner, $temporary] = $this->createCompany();
        $access = app(InitialPassword::class);
        $challenge = $access->begin($owner, $temporary);
        $this->assertNotNull($challenge);
        $replacement = app(OwnerFirstAccess::class)->reissue($operator, $tenant);
        $this->assertNull($access->begin($owner->refresh(), $temporary));
        $this->assertNotNull($access->begin($owner, $replacement['password']));
        try {
            $access->complete($challenge, ['password' => 'senha-pessoal-123', 'password_confirmation' => 'senha-pessoal-123']);
            $this->fail('A previous challenge was accepted.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('password', $failure->errors());
        }
        $this->travel(25)->hours();
        $this->assertNull($access->begin($owner, $replacement['password']));
        $replacement = app(OwnerFirstAccess::class)->reissue($operator, $tenant);
        app(ChangeTenantStatus::class)->execute($operator, $tenant, TenantStatus::Inactive, 'Pausa');
        $this->assertNull($access->begin($owner->refresh(), $replacement['password']));
        $this->assertThrows(fn () => app(OwnerFirstAccess::class)->reissue($operator, $tenant), AuthorizationException::class);
        app(ChangeTenantStatus::class)->execute($operator, $tenant, TenantStatus::Active, 'Retorno');
        $this->assertNull($access->begin($owner->refresh(), $replacement['password']));
    }

    public function test_failed_login_stays_private_and_challenge_expires_or_is_consumed_once(): void
    {
        [, , $owner, $temporary] = $this->createCompany();
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Livewire::test(CompanyLogin::class)->fillForm(['email' => $owner->email, 'password' => 'senha-incorreta'])
            ->call('authenticate')->assertHasFormErrors(['email'])->assertSet('firstAccess', false)
            ->assertSet('data.password', null);
        $this->assertGuest('web');
        $access = app(InitialPassword::class);
        $challenge = $access->begin($owner, $temporary);
        $this->travel(11)->minutes();
        $data = ['password' => 'senha-pessoal-123', 'password_confirmation' => 'senha-pessoal-123'];
        $this->assertThrows(fn () => $access->complete($challenge, $data), ValidationException::class);
        $challenge = $access->begin($owner, $temporary);
        $access->complete($challenge, $data);
        $this->assertThrows(fn () => $access->complete($challenge, $data), ValidationException::class);
        Livewire::test(CompanyLogin::class)->fillForm(['email' => $owner->email, 'password' => $temporary])
            ->call('authenticate')->assertHasFormErrors(['email']);
        $this->assertGuest('web');
        Livewire::test(CompanyLogin::class)->fillForm(['email' => $owner->email, 'password' => $data['password']])
            ->call('authenticate')->assertRedirect();
        $this->assertAuthenticatedAs($owner, 'web');
    }

    public function test_duplicate_account_does_not_change_an_existing_identity_or_create_another_company(): void
    {
        [$operator, $tenant, $owner] = $this->createCompany();
        $original = $owner->password;
        $this->actingAs($operator, 'platform');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $action = TestAction::make('reissuePassword')->table($tenant);
        Livewire::test(ListTenants::class)->call('loadTable')->searchTable($tenant->slug)
            ->assertSee('Primeiro acesso pendente')->assertActionVisible($action)
            ->callAction($action)->assertDispatched('owner-credentials')
            ->callAction('createTenant', data: ['slug' => 'duplicada'] + self::DATA)
            ->assertHasActionErrors(['owner_email']);
        $this->assertDatabaseMissing('tenants', ['slug' => 'duplicada']);
        $this->assertSame($original, $owner->fresh()->password);
        $this->assertSame(1, $owner->memberships()->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'tenant.initial_password_reissued', 'tenant_id' => $tenant->id]);
    }

    public function test_partial_company_is_rolled_back_on_permission_catalog_failure(): void
    {
        $this->mock(PermissionSeeder::class)->shouldReceive('run')->once()->andThrow(new RuntimeException('fixture'));
        try {
            $this->createCompany();
            $this->fail('The broken permission catalog should stop creation.');
        } catch (RuntimeException $failure) {
            $this->assertSame('fixture', $failure->getMessage());
        }
        $this->assertDatabaseMissing('tenants', ['slug' => self::DATA['slug']]);
        $this->assertDatabaseMissing('users', ['email' => self::DATA['owner_email']]);
        $this->assertFalse(app(TenantContext::class)->isOwner());
    }

    public function test_business_user_cannot_create_or_reissue(): void
    {
        [, $tenant, $owner] = $this->createCompany();
        $this->assertThrows(fn () => app(SaveTenant::class)->create($owner, self::DATA), AuthorizationException::class);
        $this->assertThrows(fn () => app(OwnerFirstAccess::class)->reissue($owner, $tenant), AuthorizationException::class);
    }
}
