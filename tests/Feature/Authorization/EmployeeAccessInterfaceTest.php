<?php

namespace Tests\Feature\Authorization;

use App\Enums\PermissionKey as Key;
use App\Filament\Pages\TeamSettings;
use App\Models\TenantMembership;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

class EmployeeAccessInterfaceTest extends AuthorizationTestCase
{
    private function manager(Key ...$keys): TenantMembership
    {
        $manager = TenantMembership::factory()->create();
        $this->activate($manager);
        $this->roleFor($manager, ...$keys);
        $this->actingAs($manager->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($manager->tenant);

        return $manager;
    }

    public function test_creation_needs_both_permissions_and_invites_remain_available_to_user_managers(): void
    {
        $create = TestAction::make('createEmployee')->table();
        $this->manager(Key::UsersManage);
        Livewire::test(TeamSettings::class)->assertActionHidden($create)
            ->call('selectTab', 'invites')->assertActionVisible(TestAction::make('invite')->table());

        $this->manager(Key::RolesAssign);
        Livewire::test(TeamSettings::class)->assertActionHidden($create)->assertDontSee('Convites');
    }

    public function test_only_delegable_roles_are_shown_and_creation_errors_keep_the_form_open(): void
    {
        $this->activate(TenantMembership::factory()->create());
        $foreign = $this->roleWith([Key::CustomersManage]);
        $manager = $this->manager(Key::UsersManage, Key::RolesAssign, Key::CustomersManage);
        $active = $this->roleWith([Key::CustomersManage]);
        $disabled = $this->roleWith([Key::CustomersManage]);
        $disabled->update(['active' => false]);
        $forbidden = $this->roleWith([Key::CertificatesApprove]);
        $page = Livewire::test(TeamSettings::class)->assertDontSee('Convidar usuário')
            ->mountAction(TestAction::make('createEmployee')->table())
            ->assertFormFieldExists('role_id', function (Select $select) use ($active, $disabled, $forbidden, $foreign) {
                $options = $select->getOptions();
                $this->assertSame($active->name, $options[$active->id]);
                foreach ([$foreign, $disabled, $forbidden] as $role) {
                    $this->assertArrayNotHasKey($role->id, $options);
                }

                return $select->isSearchable();
            });
        $data = ['name' => 'Usuária de teste', 'email' => $manager->user->email, 'role_id' => $active->id];
        $page->setActionData($data)->callMountedAction()->assertHasActionErrors(['email'])
            ->assertSchemaStateSet(['name' => $data['name'], 'email' => $data['email']])
            ->assertNotDispatched('employee-credentials');
        $data['email'] = 'funcionaria@example.test';
        $data['role_id'] = $foreign->id;
        $page->setActionData($data)->callMountedAction()->assertHasActionErrors(['role_id'])
            ->assertNotDispatched('employee-credentials');
        $this->assertDatabaseMissing('users', ['email' => $data['email']]);
    }

    public function test_pending_and_expired_access_can_be_reissued_without_losing_search(): void
    {
        $manager = $this->manager(Key::UsersManage, Key::RolesAssign, Key::CustomersManage);
        $role = $this->roleWith([Key::CustomersManage]);
        $email = 'pendente@example.test';
        Livewire::test(TeamSettings::class)
            ->assertActionHidden(TestAction::make('reissueEmployee')->table($manager))
            ->searchTable('pendente')->callAction(TestAction::make('createEmployee')->table(), data: [
                'name' => 'Usuário de teste', 'email' => $email, 'role_id' => $role->id,
            ])->assertHasNoActionErrors()->assertDispatched('employee-credentials')
            ->assertSet('tableSearch', 'pendente')->assertSee($email)->assertSee($role->name)->assertSee('Primeiro acesso pendente');
        $user = User::whereEmail($email)->sole();
        $action = TestAction::make('reissueEmployee')->table($user->memberships()->sole());
        $user->initial_password_expires_at = now()->subMinute();
        $user->save();
        Livewire::test(TeamSettings::class)->assertSee('Senha temporária expirada')
            ->assertActionVisible($action)->callAction($action)->assertHasNoActionErrors()
            ->assertDispatched('employee-credentials')->assertSee('Primeiro acesso pendente');
        $user->initial_password_hash = null;
        $user->initial_password_expires_at = null;
        $user->save();
        Livewire::test(TeamSettings::class)->assertActionHidden($action);
    }

    public function test_employee_credentials_are_displayed_once_in_the_browser(): void
    {
        $manager = $this->manager(Key::UsersManage, Key::RolesAssign, Key::CustomersManage);
        $this->roleWith([Key::CustomersManage])->update(['name' => 'Equipe comercial']);
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $input = new InputStream;
        $input->write(json_encode($this->get('https://localhost/app/'.$manager->tenant->slug.'/settings/users')->assertOk()->getContent(), JSON_THROW_ON_ERROR)."\n");
        $browser = new Process(['node', base_path('tests/Browser/employee-first-access.cjs')], base_path(),
            config('documents.chrome_path') ? ['PUPPETEER_EXECUTABLE_PATH' => config('documents.chrome_path')] : null, $input);
        $buffer = '';
        $browser->run(function ($type, $chunk) use (&$buffer, $input) {
            if ($type !== Process::OUT) {
                return;
            }
            $buffer .= $chunk;
            while (($end = strpos($buffer, "\n")) !== false) {
                $payload = json_decode(substr($buffer, 0, $end), true, flags: JSON_THROW_ON_ERROR);
                $buffer = substr($buffer, $end + 1);
                Livewire::flushState();
                $response = $this->postJson('https://localhost'.app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertOk();
                $input->write($response->getContent()."\n");
            }
        });
        $this->assertTrue($browser->isSuccessful(), $browser->getErrorOutput());
    }
}
