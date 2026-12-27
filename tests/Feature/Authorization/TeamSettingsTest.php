<?php

namespace Tests\Feature\Authorization;

use App\Actions\Authorization\ManageEmployeeAccess;
use App\Enums\PermissionKey;
use App\Filament\Pages\AccountProfile;
use App\Filament\Pages\TeamSettings;
use App\Filament\Support\PermissionGroups;
use App\Models\Role;
use App\Models\TenantMembership;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

class TeamSettingsTest extends AuthorizationTestCase
{
    public function test_role_creation_explains_each_permission_and_saves_only_the_selection(): void
    {
        $admin = TenantMembership::factory()->withServiceApproval()->create();
        $this->activate($admin);
        $this->roleFor($admin, ...PermissionKey::cases());
        $this->actingAs($admin->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($admin->tenant);

        $page = Livewire::test(TeamSettings::class)->call('selectTab', 'roles')
            ->mountAction(TestAction::make('createRole')->table())
            ->assertFormFieldDoesNotExist('description')
            ->assertFormFieldExists('permissions', function (CheckboxList $field) {
                $options = $field->getOptions();
                $this->assertEqualsCanonicalizing(array_column(PermissionKey::cases(), 'value'), array_keys($options));
                foreach (PermissionKey::cases() as $permission) {
                    $this->assertSame($permission->label(), $options[$permission->value]);
                    $this->assertNotEmpty(trim($permission->description()));
                    $this->assertSame($permission->description(), $field->getDescription($permission->value));
                }
                $this->assertStringContainsString('autorização técnica vigente', $field->getDescription(PermissionKey::CertificatesApprove->value));

                return $field->isSearchable();
            });

        $selected = [PermissionKey::CertificatesReview->value, PermissionKey::CertificatesApprove->value];
        $page->setActionData(['name' => 'Conferência e aprovação', 'permissions' => $selected, 'description' => 'Texto enviado pelo navegador'])
            ->callMountedAction()->assertHasNoActionErrors();
        $role = Role::where('name', 'Conferência e aprovação')->sole();
        $this->assertNull($role->description);
        $this->assertEqualsCanonicalizing($selected, $role->permissionAssignments->pluck('permission.key')->all());
    }

    public function test_role_edit_shows_current_selection_and_rejects_permissions_from_another_company(): void
    {
        $admin = TenantMembership::factory()->create();
        $other = TenantMembership::factory()->for($admin->user)->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::CertificatesPublish);
        $this->activate($admin);
        $this->roleFor($admin, PermissionKey::RolesManage, PermissionKey::CertificatesReview);
        $role = $this->roleWith([PermissionKey::CertificatesReview]);
        $role->update(['description' => 'Anotação anterior do perfil']);
        $this->actingAs($admin->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($admin->tenant);

        $forbidden = PermissionKey::CertificatesPublish;
        $page = Livewire::test(TeamSettings::class)
            ->mountAction(TestAction::make('editRole')->table($role))
            ->assertFormFieldDoesNotExist('description')
            ->assertDontSee('Anotação anterior do perfil')
            ->assertSchemaStateSet(['permissions' => [PermissionKey::CertificatesReview->value]])
            ->assertFormFieldExists('permissions', function (CheckboxList $field) use ($forbidden) {
                $groups = PermissionGroups::forOptions($field->getOptions());
                $this->assertSame(['Certificados', 'Administração e equipe'], array_keys($groups));
                $this->assertSame([PermissionKey::CertificatesReview->value], $groups['Certificados']['keys']);
                $this->assertSame([PermissionKey::RolesManage->value], $groups['Administração e equipe']['keys']);

                return $field->hasDescription(PermissionKey::CertificatesReview->value)
                    && ! $field->hasDescription($forbidden->value) && ! isset($field->getOptions()[$forbidden->value]);
            })
            ->setActionData(['permissions' => [$forbidden->value]])
            ->callMountedAction()->assertHasActionErrors(['permissions.0']);

        $this->assertSame([PermissionKey::CertificatesReview->value], $role->permissionAssignments->pluck('permission.key')->all());

        $page->setActionData(['permissions' => [], 'description' => 'Texto alterado'])->callMountedAction()->assertHasNoActionErrors();
        $this->assertFalse($role->permissionAssignments()->exists());
        $this->assertSame('Anotação anterior do perfil', $role->refresh()->description);
    }

    public function test_permission_categories_in_the_browser(): void
    {
        $admin = TenantMembership::factory()->create();
        $admin->tenant->update(['trade_name' => 'Laboratório de demonstração']);
        $admin->user->update(['name' => 'Administrador de teste']);
        $this->activate($admin);
        $this->roleFor($admin, ...PermissionKey::cases())->update(['name' => 'Gestão do laboratório']);
        $this->actingAs($admin->user);
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $input = new InputStream;
        $browser = new Process(['node', base_path('tests/Browser/role-permissions.cjs')], base_path(),
            config('documents.chrome_path') ? ['PUPPETEER_EXECUTABLE_PATH' => config('documents.chrome_path')] : null, $input, 60);
        $buffer = '';
        $browser->run(function ($type, $chunk) use (&$buffer, $input, $admin) {
            if ($type !== Process::OUT) {
                return;
            }
            $buffer .= $chunk;
            while (($end = strpos($buffer, "\n")) !== false) {
                $line = substr($buffer, 0, $end);
                $buffer = substr($buffer, $end + 1);
                Livewire::flushState();
                if ($line === 'fixture') {
                    $this->activate($admin);
                    $member = TenantMembership::factory()->for($admin->tenant)->create();
                    foreach (['Auxiliar de campo', 'Auxiliar de laboratório'] as $name) {
                        $this->roleFor($member)->update(['name' => $name]);
                    }
                    $html = $this->get('https://localhost/app/'.$admin->tenant->slug.'/settings/users')->assertOk()->getContent();
                    $input->write(json_encode($html, JSON_THROW_ON_ERROR)."\n");
                } else {
                    $result = $this->postJson('https://localhost'.app('livewire')->getUpdateUri(), json_decode($line, true), ['X-Livewire' => 'true'])->assertOk();
                    $input->write($result->getContent()."\n");
                }
            }
        });
        $this->assertTrue($browser->isSuccessful(), $browser->getErrorOutput());

        $this->activate($admin);
        $this->assertFalse(Role::where('name', 'like', 'Auxiliar%')->exists());
        foreach (['Técnico de laboratório', 'Técnico de campo'] as $name) {
            $role = Role::where('name', $name)->sole();
            $this->assertEqualsCanonicalizing([
                PermissionKey::CustodyRecord->value, PermissionKey::ExecutionsRecord->value,
                PermissionKey::CertificatesDraft->value, PermissionKey::AssetsManage->value,
            ], $role->permissionAssignments->pluck('permission.key')->all());
        }
    }

    public function test_invite_does_not_use_another_company_or_platform_mail_when_smtp_is_missing(): void
    {
        $issuer = TenantMembership::factory()->create();
        $this->activate($issuer);
        $transport = $this->captureCompanyMail();
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::UsersManage);
        $email = 'isolated@example.test';
        $this->assertThrows(fn () => app(ManageEmployeeAccess::class)->issue($other->user, 'Equipe', $email), ValidationException::class);
        $this->assertCount(0, $transport->messages());
        $this->assertFalse(DB::table('employee_invites')->where('tenant_id', $other->tenant_id)->whereNull('revoked_at')->exists());
    }

    public function test_employee_invite_requires_current_authority_and_creates_unprivileged_membership(): void
    {
        $admin = TenantMembership::factory()->withServiceApproval()->create();
        $admin->tenant->update(['slug' => 'empresa-team-'.Str::random(8)]);
        $this->activate($admin);
        $this->roleFor($admin, PermissionKey::UsersManage, PermissionKey::RolesManage, PermissionKey::RolesAssign, PermissionKey::TechnicalAuthorizationsManage);
        $email = 'employee-'.Str::random(8).'@example.test';
        $access = app(ManageEmployeeAccess::class);
        $mail = $this->captureCompanyMail();
        $access->issue($admin->user, 'Funcionário fictício', $email);
        preg_match('/#([a-f0-9]{64})/', $mail->messages()->sole()->getOriginalMessage()->getHtmlBody(), $matches);
        $token = $matches[1];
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
        Livewire::test(TeamSettings::class)->assertCanSeeTableRecords([$member])->call('selectTab', 'roles')->assertSee('Novo perfil')->call('selectTab', 'technical')->assertSee('Conceder autorização');
        $this->get('/app/profile')->assertOk()->assertSee('Nova senha');
        $this->activate($admin);
        Filament::setTenant($admin->tenant);
        Livewire::test(TeamSettings::class)->call('selectTab', 'roles')
            ->callAction(TestAction::make('createRole')->table(), data: ['name' => 'Perfil fictício', 'active' => true, 'permissions' => [PermissionKey::UsersManage->value]])
            ->assertHasNoActionErrors()->assertSee('Perfil fictício');
        $role = Role::where('name', 'Perfil fictício')->sole();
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
        $admin->tenant->update(['slug' => 'empresa-team-'.Str::lower(Str::random(8))]);
        $other = TenantMembership::factory()->create();
        $other->tenant->update(['slug' => 'empresa-team-'.Str::lower(Str::random(8))]);
        $this->activate($admin);
        $this->roleFor($admin, PermissionKey::UsersManage);
        $email = 'employee-'.Str::lower(Str::random(8)).'@example.test';
        $access = app(ManageEmployeeAccess::class);
        $mail = $this->captureCompanyMail();
        $access->issue($admin->user, 'Funcionário fictício', $email);
        $access->issue($admin->user, 'Funcionário fictício', $email);
        $this->assertCount(2, $mail->messages());
        [$first, $second] = $mail->messages()->map(function ($message) {
            $this->assertSame(1, preg_match('/#([a-f0-9]{64})/', $message->getOriginalMessage()->getHtmlBody(), $matches));

            return $matches[1];
        })->all();
        $data = ['email' => $email, 'password' => 'Senha-ficticia-12!', 'password_confirmation' => 'Senha-ficticia-12!'];
        $this->post(route('employee.claim', ['tenant' => $other->tenant->slug]), $data + ['token' => $second])->assertStatus(422);
        $this->post(route('employee.claim', ['tenant' => $admin->tenant->slug]), $data + ['token' => $first])->assertStatus(422);
        $admin->update(['status' => 'inactive', 'disabled_at' => now()]);
        $this->post(route('employee.claim', ['tenant' => $admin->tenant->slug]), $data + ['token' => $second])->assertStatus(422);
        $this->assertFalse(User::where('email', $email)->exists());
    }
}
