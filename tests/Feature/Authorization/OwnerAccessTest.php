<?php

namespace Tests\Feature\Authorization;

use App\Actions\Authorization\DeleteRole;
use App\Actions\Authorization\ManageEmployeeAccess;
use App\Actions\Authorization\ManageRoleAssignment;
use App\Actions\Authorization\SaveRole;
use App\Actions\Platform\DefineTenantOwner;
use App\Enums\PermissionKey as Key;
use App\Filament\Pages\TeamSettings;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

class OwnerAccessTest extends AuthorizationTestCase
{
    private TenantMembership $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = TenantMembership::factory()->create();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $this->owner->tenant, $this->owner->id, 'Empresa legada', 'password');
        $this->owner->refresh();
        $this->activate($this->owner);
    }

    public function test_owner_can_manage_own_assignments_and_remove_last_profile_without_losing_authority(): void
    {
        $user = $this->owner->user;
        $this->assertEqualsCanonicalizing(array_column(Key::cases(), 'value'), app(PermissionResolver::class)->effectiveKeys($user));
        $role = $this->roleWith([Key::RolesManage]);
        $assign = app(ManageRoleAssignment::class);
        $assign->assign($user, $this->owner, $role);
        app(SaveRole::class)->execute($user, $role, 'Diretoria', null, false, []);
        $assign->revoke($user, $this->owner, $role);
        app(SaveRole::class)->execute($user, $role, 'Diretoria', null, true, [Key::UsersManage]);
        $assign->assign($user, $this->owner, $role);
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->owner->tenant);
        $page = Livewire::test(TeamSettings::class)->assertSee('Proprietário')->call('selectTab', 'roles');
        $action = TestAction::make('deleteRole')->table($role);
        $page->mountAction($action)->assertSet('deletionImpact.count', 1)->assertSet('deletionImpact.without', 1)
            ->unmountAction();
        $this->assertTrue(Role::whereKey($role->id)->exists());
        $page->callAction($action)->assertHasNoActionErrors();
        $this->assertSame(0, Role::count());
        $this->assertSame(0, $this->owner->roleAssignments()->count());
        $this->assertTrue($user->can('create', Role::class));
        $this->assertDatabaseHas('activity_logs', ['action' => 'role.deleted', 'subject_id' => $role->id, 'actor_user_id' => $user->id]);
    }

    public function test_bulk_deletion_counts_distinct_members_and_last_active_profiles_and_audits_each_role(): void
    {
        $member = TenantMembership::factory()->for($this->owner->tenant)->create();
        $other = TenantMembership::factory()->for($this->owner->tenant)->create();
        $first = $this->roleFor($member, Key::CustomersManage);
        $second = $this->roleFor($member, Key::UsersManage);
        app(ManageRoleAssignment::class)->assign($this->owner->user, $other, $second);
        $kept = $this->roleFor($other, Key::AssetsManage);
        $inactive = $this->roleFor($member, Key::RolesAssign);
        $inactive->update(['active' => false]);

        $this->actingAs($this->owner->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->owner->tenant);
        $action = TestAction::make('deleteRoles')->table()->bulk();
        $page = Livewire::test(TeamSettings::class)->call('selectTab', 'roles')
            ->selectTableRecords([$second, $first])->mountAction($action)
            ->assertSet('deletionImpact.count', 2)->assertSet('deletionImpact.without', 1)
            ->assertMountedActionModalSee(['Excluir 2 perfis?', '1 ficará sem perfil ativo.'])
            ->assertSet('deletionImpact.names', [$first->name, $second->name])->unmountAction();
        $this->assertSame(4, Role::count());
        $this->assertSame(2, $second->membershipAssignments()->count());

        $page->selectTableRecords([$second, $first])->callAction($action)->assertHasNoActionErrors()
            ->assertDispatched('refresh-topbar')->assertDispatched('deselectAllTableRecords')
            ->assertCanNotSeeTableRecords([$first, $second])->assertCanSeeTableRecords([$kept, $inactive]);
        $this->assertSame([$kept->id], $other->roleAssignments()->pluck('role_id')->all());
        $this->assertSame([$inactive->id], $member->roleAssignments()->pluck('role_id')->all());
        $this->assertTrue($this->owner->user->can('create', Role::class));
        foreach ([$first, $second] as $role) {
            $log = ActivityLog::where('tenant_id', $this->owner->tenant_id)->where('action', 'role.deleted')
                ->where('subject_id', $role->id)->sole();
            $this->assertSame($this->owner->user_id, $log->actor_user_id);
            $this->assertSame(1, $log->before_data['without_active_role']);
            $this->assertSame($role->name, $log->before_data['name']);
            $this->assertDatabaseMissing('role_permission', ['role_id' => $role->id]);
        }
    }

    public function test_bulk_confirmation_rejects_changed_selection_and_changed_assignments_without_partial_deletion(): void
    {
        $first = $this->roleWith([]);
        $second = $this->roleWith([]);
        $third = $this->roleWith([]);
        $this->actingAs($this->owner->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->owner->tenant);
        $action = TestAction::make('deleteRoles')->table()->bulk();
        $page = Livewire::test(TeamSettings::class)->call('selectTab', 'roles')
            ->selectTableRecords([$first, $second])->mountAction($action)
            ->selectTableRecords([$first, $third])->callMountedAction()
            ->assertNotified('Confirme o impacto atualizado');
        $page->selectTableRecords([$first, $second])->mountAction($action);
        app(ManageRoleAssignment::class)->assign($this->owner->user, $this->owner, $second);
        $page->callMountedAction()->assertNotified('Confirme o impacto atualizado');
        $this->assertSame(3, Role::count());
        $this->assertTrue($second->membershipAssignments()->exists());
        $this->assertDatabaseMissing('activity_logs', ['tenant_id' => $this->owner->tenant_id, 'action' => 'role.deleted']);
    }

    public function test_bulk_deletion_rejects_foreign_protected_and_non_delegable_profiles_and_rechecks_grants(): void
    {
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $foreign = $this->roleWith([]);
        $this->activate($this->owner);
        $manager = TenantMembership::factory()->for($this->owner->tenant)->create();
        $employee = TenantMembership::factory()->for($this->owner->tenant)->create();
        $own = $this->roleFor($manager, Key::RolesManage);
        $protected = $this->roleFor($this->owner);
        $higher = $this->roleWith([Key::CompanyManage]);
        $available = $this->roleWith([]);
        $assigned = $this->roleFor($employee);
        $this->activate($manager);
        $delete = app(DeleteRole::class);
        $user = $manager->user;
        $ids = [$available->id, $assigned->id];
        $this->assertDenied(fn () => $delete->impact($user, $ids));
        $grant = $this->roleFor($manager, Key::RolesAssign);
        foreach ([$foreign, $protected, $higher, $own] as $forbidden) {
            $this->assertDenied(fn () => $delete->impact($user, [$available->id, $forbidden->id]));
            $this->assertDenied(fn () => $delete->execute($user, [$available->id, $forbidden->id], 'invalid'));
        }
        $impact = $delete->impact($user, $ids);
        $grant->update(['active' => false]);
        $this->assertDenied(fn () => $delete->execute($user, $ids, $impact['fingerprint']));
        $this->assertSame(2, Role::whereKey($ids)->count());
        $grant->update(['active' => true]);
        $delete->execute($user, $ids, $impact['fingerprint']);
        $this->assertSame(0, Role::whereKey($ids)->count());
        $this->assertDatabaseHas('roles', ['id' => $foreign->id, 'tenant_id' => $other->tenant_id]);
    }

    public function test_assignment_only_access_cannot_delete_and_a_forged_mixed_selection_is_blocked(): void
    {
        $manager = TenantMembership::factory()->for($this->owner->tenant)->create();
        $this->roleFor($manager, Key::RolesAssign);
        $target = $this->roleWith([]);
        $protected = $this->roleFor($this->owner);
        $ids = [$target->id, $protected->id];
        $this->activate($manager);
        $this->actingAs($manager->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($manager->tenant);
        $action = TestAction::make('deleteRoles')->table()->bulk();
        Livewire::test(TeamSettings::class)->call('selectTab', 'roles')->assertActionHidden($action);
        $this->assertDenied(fn () => app(DeleteRole::class)->impact($manager->user, [$target->id]));

        $this->roleFor($manager, Key::RolesManage);
        Livewire::test(TeamSettings::class)->call('selectTab', 'roles')->assertActionVisible($action)
            ->call('getAllSelectableTableRecordKeys')->assertReturned([(string) $target->id])
            ->selectTableRecords($ids)->mountAction($action)->assertNotified('Seleção indisponível')
            ->assertSet('deletionImpact', []);
        $this->assertSame(2, Role::whereKey($ids)->count());
    }

    public function test_restricted_owner_cannot_bulk_delete_acting_role_or_exceed_delegation(): void
    {
        $acting = $this->roleWith([Key::RolesManage, Key::RolesAssign]);
        $higher = $this->roleWith([Key::CompanyManage]);
        $regular = $this->roleWith([]);
        $user = $this->owner->user;
        app(TenantContext::class)->activate($user, $this->owner->tenant, $acting->id);
        $delete = app(DeleteRole::class);
        foreach ([$acting, $higher] as $forbidden) {
            $this->assertDenied(fn () => $delete->impact($user, [$regular->id, $forbidden->id]));
        }
        $this->assertSame(3, Role::count());
    }

    public function test_even_a_fully_delegated_manager_cannot_change_the_owner_or_delete_their_profile(): void
    {
        $manager = TenantMembership::factory()->for($this->owner->tenant)->create();
        $this->roleFor($manager, ...Key::cases())->update(['name' => 'Proprietário']);
        $role = $this->roleFor($this->owner, Key::CompanyManage);
        $this->activate($manager);
        $this->assertFalse(app(TenantContext::class)->isOwner());
        $this->assertDenied(fn () => app(ManageRoleAssignment::class)->revoke($manager->user, $this->owner, $role));
        $this->assertDenied(fn () => app(ManageRoleAssignment::class)->assign($manager->user, $this->owner, $this->roleWith([])));
        $this->assertDenied(fn () => app(DeleteRole::class)->execute($manager->user, $role, 'invalid'));
        try {
            app(ManageEmployeeAccess::class)->changeStatus($manager->user, $this->owner, false);
            $this->fail('Owner cannot be disabled.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertTrue($this->owner->user->canAccessTenant($this->owner->tenant));
    }

    public function test_deletion_rechecks_impact_and_preserves_other_roles(): void
    {
        $member = TenantMembership::factory()->for($this->owner->tenant)->create();
        $role = $this->roleFor($member, Key::CustomersManage);
        $delete = app(DeleteRole::class);
        $user = $this->owner->user;
        $impact = $delete->impact($user, $role);
        $this->assertSame(1, $impact['without']);
        $this->roleFor($member, Key::UsersManage);
        try {
            $delete->execute($user, $role, $impact['fingerprint']);
            $this->fail('Stale confirmation.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('role', $error->errors());
        }
        $impact = $delete->impact($user, $role);
        $this->assertSame(0, $impact['without']);
        $delete->execute($user, $role, $impact['fingerprint']);
        $this->activate($member);
        $this->assertTrue($member->user->can('users.manage'));
        $this->assertFalse($member->user->can('customers.manage'));
    }

    public function test_owner_and_delegate_invite_by_company_mail_without_exposing_the_link(): void
    {
        $this->activate($this->owner);
        $transport = $this->captureCompanyMail();
        $employee = TenantMembership::factory()->for($this->owner->tenant)->create();
        $this->roleFor($employee, Key::UsersManage);
        $access = app(ManageEmployeeAccess::class);
        foreach ([$this->owner, $employee] as $issuer) {
            $this->activate($issuer);
            $email = "new-{$issuer->id}@example.test";
            $access->issue($issuer->user, 'Equipe', $email);
            $mail = $transport->messages()->last()->getOriginalMessage();
            $this->assertSame($email, $mail->getTo()[0]->getAddress());
            preg_match('/#([a-f0-9]{64})/', $mail->getHtmlBody(), $matches);
            app(TenantContext::class)->clear();
            $access->claim($issuer->tenant, $matches[1], $email, 'senha-de-teste-123');
            $member = User::where('email', $email)->sole()->memberships()->sole();
            $this->activate($member);
            $this->assertDenied(fn () => $access->issue($member->user, 'Equipe', 'extra@example.test'));
        }
        $this->assertCount(2, $transport->messages());
    }
}
