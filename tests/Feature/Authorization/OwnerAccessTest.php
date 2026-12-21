<?php

namespace Tests\Feature\Authorization;

use App\Actions\Authorization\DeleteRole;
use App\Actions\Authorization\ManageEmployeeAccess;
use App\Actions\Authorization\ManageRoleAssignment;
use App\Actions\Authorization\SaveRole;
use App\Actions\Platform\DefineTenantOwner;
use App\Enums\PermissionKey as Key;
use App\Filament\Pages\TeamSettings;
use App\Mail\EmployeeInvitationMail;
use App\Models\Role;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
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

    public function test_owner_and_delegate_invite_by_mail_outside_preview_without_exposing_the_link(): void
    {
        Mail::fake();
        $employee = TenantMembership::factory()->for($this->owner->tenant)->create();
        $this->roleFor($employee, Key::UsersManage);
        $access = app(ManageEmployeeAccess::class);
        foreach ([$this->owner, $employee] as $issuer) {
            $this->activate($issuer);
            $email = "new-{$issuer->id}@example.test";
            $this->assertNull($access->issue($issuer->user, 'Equipe', $email));
            $mail = Mail::sent(EmployeeInvitationMail::class)->last();
            $this->assertTrue($mail->hasTo($email));
            app(TenantContext::class)->clear();
            $access->claim($issuer->tenant, parse_url($mail->acceptUrl, PHP_URL_FRAGMENT), $email, 'senha-de-teste-123');
            $member = User::where('email', $email)->sole()->memberships()->sole();
            $this->activate($member);
            $this->assertDenied(fn () => $access->issue($member->user, 'Equipe', 'extra@example.test'));
        }
        Mail::assertSentCount(2);
    }
}
