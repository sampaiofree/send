<?php

namespace Tests\Feature\Authorization;

use App\Actions\Authorization\ManageEmployeeAccess;
use App\Enums\PermissionKey;
use App\Filament\Pages\AccountProfile;
use App\Filament\Pages\TeamSettings;
use App\Models\Role;
use App\Models\TenantMembership;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;

class TeamSettingsTest extends AuthorizationTestCase
{
    public function test_employee_invite_requires_current_authority_and_creates_unprivileged_membership(): void
    {
        $admin = TenantMembership::factory()->create();
        $admin->tenant->update(['slug' => 'ui-preview-team-'.Str::random(8)]);
        $this->activate($admin);
        $this->roleFor($admin, PermissionKey::UsersManage, PermissionKey::RolesManage, PermissionKey::RolesAssign, PermissionKey::TechnicalAuthorizationsManage);
        $email = 'employee-'.Str::random(8).'@example.test';
        $access = app(ManageEmployeeAccess::class);
        $token = parse_url($access->issue($admin->user, 'Funcionário fictício', $email), PHP_URL_FRAGMENT);
        $url = route('employee.claim', ['tenant' => $admin->tenant->slug]);
        $password = 'Senha-ficticia-12!';
        $this->post($url, ['token' => $token, 'email' => 'other@example.test', 'password' => $password, 'password_confirmation' => $password])->assertStatus(422);
        $this->post($url, ['token' => $token, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertOk()->assertSee('Seu acesso está ativo');
        $this->post($url, ['token' => $token, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertStatus(422);
        $user = User::where('email', Str::lower($email))->sole();
        $this->assertTrue(Hash::check($password, $user->password));
        $member = $user->memberships()->sole();
        $this->assertSame($admin->tenant_id, $member->tenant_id);
        $this->assertSame(0, DB::table('tenant_user_role')->where('tenant_user_id', $member->id)->count());
        $this->actingAs($user)->get('/app/'.$admin->tenant->slug)->assertOk()->assertDontSee('Equipe e permissões');
        $this->get('/app/'.$admin->tenant->slug.'/settings/users')->assertForbidden();
        $this->activate($admin);
        $access->changeStatus($admin->user, $member, false);
        $this->assertNotSame(200, $this->get('/app/'.$admin->tenant->slug)->status());
        $this->activate($admin);
        $access->changeStatus($admin->user, $member, true);
        $this->actingAs($admin->user)->withSession(['password_hash_web' => $admin->user->password])->get('/app/'.$admin->tenant->slug.'/settings/users')->assertOk()->assertSee('Funcionário fictício');
        $this->activate($admin);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($admin->tenant);
        Livewire::test(TeamSettings::class)->assertCanSeeTableRecords([$member])->call('selectTab', 'roles')->assertSee('Novo papel')->call('selectTab', 'technical')->assertSee('Conceder autorização');
        $this->get('/app/profile')->assertOk()->assertSee('Nova senha');
        $this->activate($admin);
        Filament::setTenant($admin->tenant);
        Livewire::test(TeamSettings::class)->call('selectTab', 'roles')
            ->callAction(TestAction::make('createRole')->table(), data: ['name' => 'Papel fictício', 'active' => true, 'permissions' => [PermissionKey::UsersManage->value]])
            ->assertHasNoActionErrors()->assertSee('Papel fictício');
        $role = Role::where('name', 'Papel fictício')->sole();
        Livewire::test(TeamSettings::class)->callAction(TestAction::make('assignRole')->table($member), data: ['role_id' => $role->id])->assertHasNoActionErrors();
        $this->assertDatabaseHas('tenant_user_role', ['tenant_user_id' => $member->id, 'role_id' => $role->id]);
        $this->assertDatabaseMissing('activity_logs', ['action' => 'employee_invite.claimed', 'context' => $token]);
    }

    public function test_account_password_change_requires_current_password_and_clears_credentials(): void
    {
        $user = User::factory()->create(['password' => 'Senha-atual-demo-2026!']);
        $member = TenantMembership::factory()->for($user)->create();
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        $page = Livewire::test(AccountProfile::class);
        $page->fillForm(['password' => 'Nova-senha-demo-2026!', 'passwordConfirmation' => 'Nova-senha-demo-2026!', 'currentPassword' => 'errada'])->call('save')->assertHasFormErrors(['currentPassword']);
        $page->assertSet('data.password', null);
        $this->assertTrue(Hash::check('Senha-atual-demo-2026!', $user->fresh()->password));
        $page->fillForm(['password' => 'Nova-senha-demo-2026!', 'passwordConfirmation' => 'Nova-senha-demo-2026!', 'currentPassword' => 'Senha-atual-demo-2026!'])->call('save')->assertHasNoFormErrors();
        $this->assertTrue(Hash::check('Nova-senha-demo-2026!', $user->fresh()->password));
        $page->assertSet('data.password', null)->assertSet('data.currentPassword', null);
    }

    public function test_employee_invite_is_scoped_and_revoked_issuer_cannot_be_used(): void
    {
        $admin = TenantMembership::factory()->create();
        $admin->tenant->update(['slug' => 'ui-preview-team-'.Str::lower(Str::random(8))]);
        $other = TenantMembership::factory()->create();
        $other->tenant->update(['slug' => 'ui-preview-team-'.Str::lower(Str::random(8))]);
        $this->activate($admin);
        $this->roleFor($admin, PermissionKey::UsersManage);
        $email = 'employee-'.Str::lower(Str::random(8)).'@example.test';
        $access = app(ManageEmployeeAccess::class);
        $first = parse_url($access->issue($admin->user, 'Funcionário fictício', $email), PHP_URL_FRAGMENT);
        $second = parse_url($access->issue($admin->user, 'Funcionário fictício', $email), PHP_URL_FRAGMENT);
        $data = ['email' => $email, 'password' => 'Senha-ficticia-12!', 'password_confirmation' => 'Senha-ficticia-12!'];
        $this->post(route('employee.claim', ['tenant' => $other->tenant->slug]), $data + ['token' => $second])->assertStatus(422);
        $this->post(route('employee.claim', ['tenant' => $admin->tenant->slug]), $data + ['token' => $first])->assertStatus(422);
        $admin->update(['status' => 'inactive', 'disabled_at' => now()]);
        $this->post(route('employee.claim', ['tenant' => $admin->tenant->slug]), $data + ['token' => $second])->assertStatus(422);
        $this->assertFalse(User::where('email', $email)->exists());
    }
}
