<?php

namespace Tests\Feature\Authorization;

use App\Actions\Authorization\EmployeeFirstAccess;
use App\Actions\Authorization\ManageEmployeeAccess;
use App\Actions\Platform\DefineTenantOwner;
use App\Enums\PermissionKey as Key;
use App\Filament\Pages\CompanyLogin;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Authorization\InitialPassword;
use App\Services\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class EmployeeLoginTest extends AuthorizationTestCase
{
    private const PERSONAL = ['password' => 'pessoal-de-teste', 'password_confirmation' => 'pessoal-de-teste'];

    private function provision(): array
    {
        $manager = TenantMembership::factory()->create();
        $this->activate($manager);
        $this->roleFor($manager, Key::RolesAssign, Key::UsersManage, Key::CustomersManage);
        $role = $this->roleWith([Key::CustomersManage]);
        $result = app(EmployeeFirstAccess::class)->create($manager->user, 'Ana Teste', 'ana-login@example.test', $role->id);

        return [$manager, User::whereEmail($result['email'])->sole(), $result['password']];
    }

    public function test_only_a_personal_password_starts_a_session_with_the_assigned_role(): void
    {
        [$manager, $user, $temporary] = $this->provision();
        app(TenantContext::class)->clear();
        Filament::setCurrentPanel(Filament::getPanel('app'));
        $login = Livewire::test(CompanyLogin::class)
            ->fillForm(['email' => $user->email, 'password' => $temporary])->call('authenticate')
            ->assertHasNoFormErrors()->assertSet('firstAccess', true)->assertDontSee($temporary);
        $this->assertGuest('web');
        $login->fillForm(['password' => $temporary, 'password_confirmation' => $temporary])
            ->call('authenticate')->assertHasFormErrors(['password'])->assertSet('data.password', null);
        $this->assertGuest('web');
        $login->fillForm(self::PERSONAL)->call('authenticate')->assertHasNoFormErrors()->assertRedirect();
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNull($user->refresh()->initial_password_hash);
        $this->assertNull($user->initial_password_expires_at);
        $this->assertNull($user->email_verified_at);
        $this->assertTrue(Hash::check(self::PERSONAL['password'], $user->password));
        $this->assertFalse(Hash::check($temporary, $user->password));
        $this->assertDatabaseHas('activity_logs', ['tenant_id' => $manager->tenant_id,
            'actor_user_id' => $user->id, 'action' => 'employee.first_access_completed']);
        $this->activate($user->memberships()->sole());
        $this->assertTrue($user->can(Key::CustomersManage->value));
        $this->assertFalse($user->can(Key::UsersManage->value));
        $this->get('/app/'.$manager->tenant->slug.'/settings/users')->assertForbidden();
    }

    public function test_an_interrupted_first_login_cannot_be_completed_after_reissue_suspension_or_use(): void
    {
        [$manager, $user, $temporary] = $this->provision();
        $employee = $user->memberships()->sole();
        $access = app(EmployeeFirstAccess::class);
        $passwords = app(InitialPassword::class);
        $started = $passwords->begin($user, $temporary);
        $replacement = $access->reissue($manager->user, $employee);
        $this->assertNull($passwords->begin($user->refresh(), $temporary));
        $this->assertThrows(fn () => $passwords->complete($started, self::PERSONAL), ValidationException::class);
        $started = $passwords->begin($user, $replacement['password']);
        app(ManageEmployeeAccess::class)->changeStatus($manager->user, $employee, false);
        app(ManageEmployeeAccess::class)->changeStatus($manager->user, $employee, true);
        $this->assertThrows(fn () => $passwords->complete($started, self::PERSONAL), ValidationException::class);
        $replacement = $access->reissue($manager->user, $employee);
        $started = $passwords->begin($user->refresh(), $replacement['password']);
        $passwords->complete($started, self::PERSONAL);
        $this->assertThrows(fn () => $passwords->complete($started, self::PERSONAL), ValidationException::class);
        $this->assertDenied(fn () => $access->reissue($manager->user, $employee));
    }

    public function test_pending_employee_cannot_be_selected_as_a_legacy_owner_or_reuse_a_challenge_after_another_link(): void
    {
        [$manager, $user, $temporary] = $this->provision();
        $member = $user->memberships()->sole();
        app(TenantContext::class)->clear();
        $operator = User::factory()->platformAdmin()->create();
        $this->assertThrows(fn () => app(DefineTenantOwner::class)->resolve(
            $operator, $manager->tenant, $member->id, 'Legado', 'password',
        ), ValidationException::class);
        $this->assertNull($manager->tenant->refresh()->owner_membership_id);
        $passwords = app(InitialPassword::class);
        $challenge = $passwords->begin($user, $temporary);
        TenantMembership::factory()->for($user)->create();
        $this->assertNull($passwords->begin($user, $temporary));
        $this->assertThrows(fn () => $passwords->complete($challenge, self::PERSONAL), ValidationException::class);
    }
}
