<?php

namespace Tests\Feature\Authorization;

use App\Actions\Authorization\EmployeeFirstAccess;
use App\Actions\Authorization\ManageEmployeeAccess;
use App\Actions\Platform\ChangeTenantStatus;
use App\Actions\Platform\DefineTenantOwner;
use App\Enums\PermissionKey as Key;
use App\Enums\TenantStatus;
use App\Models\Role;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmployeeFirstAccessTest extends AuthorizationTestCase
{
    private EmployeeFirstAccess $access;

    private TenantMembership $manager;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = TenantMembership::factory()->create();
        $this->activate($this->manager);
        $this->roleFor($this->manager, Key::UsersManage, Key::RolesAssign, Key::AssetsManage);
        $this->role = $this->roleWith([Key::AssetsManage]);
        $this->access = app(EmployeeFirstAccess::class);
    }

    private function employee(): TenantMembership
    {
        $result = $this->access->create($this->manager->user, 'Equipe', Str::uuid().'@example.test', $this->role->id);

        return User::whereEmail($result['email'])->sole()->memberships()->sole();
    }

    public function test_direct_creation_provisions_one_profile_without_smtp_or_personal_password(): void
    {
        Mail::fake();
        $this->freezeSecond();
        $actor = $this->manager->user;
        $result = $this->access->create($actor, '  Maria Teste  ', '  Maria@Example.Test ', $this->role->id);
        Mail::assertNothingOutgoing();
        $this->assertSame('maria@example.test', $result['email']);
        $user = User::whereEmail($result['email'])->sole();
        $this->assertSame('Maria Teste', $user->name);
        $this->assertNull($user->email_verified_at);
        $this->assertFalse($user->is_platform_admin);
        $this->assertTrue($user->initial_password_expires_at->equalTo(now()->addDay()));
        $this->assertTrue(Hash::check($result['password'], $user->initial_password_hash));
        $this->assertFalse(Hash::check($result['password'], $user->password));
        $this->assertStringNotContainsString($user->initial_password_hash, $user->toJson());
        $member = $user->memberships()->sole();
        $this->assertSame($this->manager->tenant_id, $member->tenant_id);
        $this->assertSame($this->role->id, $member->roleAssignments()->sole()->role_id);
        $this->assertFalse($member->technicalAuthorizations()->exists());
        $this->assertDatabaseMissing('employee_invites', ['tenant_id' => $member->tenant_id]);
        foreach (['employee.created', 'role.assigned'] as $event) {
            $this->assertDatabaseHas('activity_logs', ['tenant_id' => $member->tenant_id, 'actor_user_id' => $actor->id,
                'action' => $event, 'subject_id' => $member->id, 'subject_type' => 'tenant_user']);
        }
        $logs = DB::table('activity_logs')->where('tenant_id', $member->tenant_id)->get()->toJson();
        $this->assertStringNotContainsString($result['password'], $logs);
        $this->assertStringNotContainsString($user->initial_password_hash, $logs);
    }

    public function test_only_pending_invites_for_this_company_are_revoked(): void
    {
        $email = 'pessoa@example.test';
        $other = TenantMembership::factory()->create();
        foreach ([$this->manager, $other] as $issuer) {
            DB::table('employee_invites')->insert(['tenant_id' => $issuer->tenant_id,
                'requested_by_membership_id' => $issuer->id, 'recipient_name' => 'Pessoa', 'recipient_email' => $email,
                'token_hash' => bin2hex(random_bytes(32)), 'expires_at' => now()->addMinutes(30)]);
        }
        $this->access->create($this->manager->user, 'Pessoa', $email, $this->role->id);
        $this->assertDatabaseMissing('employee_invites', ['tenant_id' => $this->manager->tenant_id, 'revoked_at' => null]);
        $this->assertDatabaseHas('employee_invites', ['tenant_id' => $other->tenant_id, 'revoked_at' => null]);
        $this->assertDatabaseHas('activity_logs', ['tenant_id' => $this->manager->tenant_id, 'action' => 'employee_invite.revoked']);
    }

    public function test_rejects_invalid_inputs_and_existing_accounts_including_other_companies_without_modifying_them(): void
    {
        $actor = $this->manager->user;
        $this->assertThrows(fn () => $this->access->create($actor, ' ', 'inválido', $this->role->id),
            fn (ValidationException $error) => isset($error->errors()['name'], $error->errors()['email']));
        foreach ([$this->employee()->user, TenantMembership::factory()->create()->user,
            User::factory()->platformAdmin()->create(), User::factory()->disabled()->create()] as $existing) {
            $before = $existing->refresh()->getAttributes();
            $links = $existing->memberships()->pluck('id')->all();
            $this->assertThrows(fn () => $this->access->create($actor, 'Outro nome', strtoupper($existing->email), $this->role->id),
                fn (ValidationException $error) => isset($error->errors()['email']));
            $this->assertSame($before, $existing->fresh()->getAttributes());
            $this->assertSame($links, $existing->memberships()->pluck('id')->all());
        }
    }

    public function test_foreign_inactive_and_excessive_roles_are_neither_offered_nor_accepted(): void
    {
        $actor = $this->manager->user;
        $higher = $this->roleWith([Key::RolesManage]);
        $inactive = $this->roleWith([Key::AssetsManage]);
        $inactive->update(['active' => false]);
        $this->activate(TenantMembership::factory()->create());
        $foreign = $this->roleWith([Key::AssetsManage]);
        $this->activate($this->manager);
        $options = $this->access->delegableRoles($actor);
        $this->assertSame($this->role->name, $options[$this->role->id]);
        foreach ([$higher, $inactive, $foreign] as $role) {
            $this->assertArrayNotHasKey($role->id, $options);
            $this->assertThrows(fn () => $this->access->create($actor, 'Equipe', 'blocked@example.test', $role->id),
                fn (ValidationException $error) => isset($error->errors()['role_id']));
        }
        $this->assertDatabaseMissing('users', ['email' => 'blocked@example.test']);
    }

    public function test_inactive_local_membership_is_preserved_and_the_manager_is_directed_to_reactivate_it(): void
    {
        $employee = $this->employee();
        $actor = $this->manager->user;
        app(ManageEmployeeAccess::class)->changeStatus($actor, $employee, false);
        $this->assertThrows(fn () => $this->access->create($actor, 'Outra pessoa', $employee->user->email, $this->role->id),
            fn (ValidationException $error) => str_contains($error->errors()['email'][0], 'Reativar acesso'));
        $this->assertNotNull($employee->refresh()->disabled_at);
        $this->assertSame(1, $employee->user->memberships()->count());
    }

    public function test_assignment_failure_rolls_back_identity_membership_and_audit(): void
    {
        Gate::before(fn (User $actor, string $ability) => $ability === 'assign' ? false : null);
        $this->assertDenied(fn () => $this->access->create($this->manager->user, 'Equipe', 'rollback@example.test', $this->role->id));
        $this->assertDatabaseMissing('users', ['email' => 'rollback@example.test']);
        $this->assertSame(1, $this->manager->tenant->memberships()->count());
        $this->assertDatabaseMissing('activity_logs', ['tenant_id' => $this->manager->tenant_id, 'action' => 'employee.created']);
    }

    public function test_both_grants_are_required_for_creation_and_reissue_even_for_owner_using_restricted_profile(): void
    {
        $employee = $this->employee();
        foreach ([Key::UsersManage, Key::RolesAssign] as $permission) {
            $staff = TenantMembership::factory()->for($this->manager->tenant)->create();
            $this->roleFor($staff, $permission, Key::AssetsManage);
            $this->activate($staff);
            $this->assertSame([], $this->access->delegableRoles($staff->user));
            $this->assertDenied(fn () => $this->access->create($staff->user, 'Equipe', 'blocked@example.test', $this->role->id));
            $this->assertDenied(fn () => $this->access->reissue($staff->user, $employee));
        }
        $context = app(TenantContext::class);
        $context->clear();
        $owner = TenantMembership::factory()->for($this->manager->tenant)->create();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $owner->tenant, $owner->id, 'Legado', 'password');
        $this->activate($owner);
        $this->access->create($owner->user, 'Equipe', 'allowed@example.test', $this->role->id);
        $this->assertTrue($this->access->canReissue($owner->user, $employee));
        $context->activate($owner->user, $owner->tenant, $this->role->id);
        $this->assertDenied(fn () => $this->access->create($owner->user, 'Equipe', 'blocked@example.test', $this->role->id));
        $this->assertDenied(fn () => $this->access->reissue($owner->user, $employee));
    }

    public function test_reissue_rechecks_the_target_and_every_role_before_replacing_an_expired_password(): void
    {
        $member = $this->employee();
        $actor = $this->manager->user;
        $this->travel(25)->hours();
        $this->assertTrue($this->access->canReissue($actor, $member));
        $new = $this->access->reissue($actor, $member);
        $this->assertTrue(Hash::check($new['password'], $member->user->initial_password_hash));
        $this->assertDatabaseHas('activity_logs', ['actor_user_id' => $actor->id, 'subject_id' => $member->id,
            'action' => 'employee.initial_password_reissued']);
        $this->roleFor($member, Key::CertificatesApprove);
        $this->assertFalse($this->access->canReissue($actor, $member));
        $this->assertDenied(fn () => $this->access->reissue($actor, $member));
        $this->assertDenied(fn () => $this->access->reissue($actor, $this->manager));
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, Key::UsersManage, Key::RolesAssign, Key::AssetsManage, Key::CertificatesApprove);
        $this->assertDenied(fn () => $this->access->reissue($other->user, $member));
        $this->assertTrue(Hash::check($new['password'], $member->user->fresh()->initial_password_hash));
    }

    public function test_shared_identity_and_portal_links_prevent_reissue_and_list_render_needs_no_per_row_queries(): void
    {
        $actor = $this->manager->user;
        $regular = $this->employee();
        $shared = $this->employee();
        $portal = $this->employee();
        $other = TenantMembership::factory()->for($shared->user)->create();
        $customer = DB::table('customers')->insertGetId(['tenant_id' => $other->tenant_id, 'internal_code' => 'CLI-001',
            'legal_name' => 'Cliente fictício', 'person_type' => 'company']);
        DB::table('customer_portal_users')->insert(['tenant_id' => $other->tenant_id, 'customer_id' => $customer,
            'user_id' => $portal->user_id, 'status' => 'active', 'activated_at' => now()]);
        $this->assertDenied(fn () => $this->access->reissue($actor, $shared));
        $this->assertDenied(fn () => $this->access->reissue($actor, $portal));

        $members = $this->manager->tenant->memberships()->with(['user' => fn ($query) => $query->withExclusiveFirstAccess(),
            'roleAssignments.role.permissionAssignments.permission'])->get();
        $permissions = app(PermissionResolver::class);
        $permissions->beginListRender();
        try {
            $permissions->effectiveKeys($actor);
            DB::enableQueryLog();
            $before = count(DB::getQueryLog());
            $eligible = $members->filter(fn ($member) => $this->access->canReissue($actor, $member));
            $this->assertCount($before, DB::getQueryLog());
            $this->assertSame([$regular->id], $eligible->pluck('id')->all());
        } finally {
            DB::disableQueryLog();
            $permissions->endListRender();
        }
    }

    public function test_deactivation_invalidates_pending_password_even_after_reactivation(): void
    {
        $this->freezeSecond();
        $member = $this->employee();
        $actor = $this->manager->user;
        $manager = app(ManageEmployeeAccess::class);
        $manager->changeStatus($actor, $member, false);
        $this->assertDenied(fn () => $this->access->reissue($actor, $member));
        $manager->changeStatus($actor, $member, true);
        $this->assertFalse($member->user->initial_password_expires_at->isFuture());
        $this->access->reissue($actor, $member);
        $this->assertTrue($member->user->refresh()->initial_password_expires_at->isFuture());
        app(TenantContext::class)->clear();
        $platform = User::factory()->platformAdmin()->create();
        $status = app(ChangeTenantStatus::class);
        $status->execute($platform, $member->tenant, TenantStatus::Inactive, 'Pausa');
        $status->execute($platform, $member->tenant, TenantStatus::Active, 'Retorno');
        $this->assertFalse($member->user->refresh()->initial_password_expires_at->isFuture());
    }
}
