<?php

namespace Tests\Feature\Authorization;

use App\Actions\Authorization\SwitchActingMode;
use App\Actions\Platform\DefineTenantOwner;
use App\Enums\PermissionKey as Key;
use App\Filament\Pages\TeamSettings;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

class ApprovalModeInterfaceTest extends AuthorizationTestCase
{
    private function signIn(TenantMembership $member): void
    {
        $this->activate($member);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
    }

    private function owner(): TenantMembership
    {
        $owner = TenantMembership::factory()->withServiceApproval()->create();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $owner->tenant, $owner->id, 'Empresa legada', 'password');
        $this->signIn($owner->refresh());

        return $owner;
    }

    public function test_owner_previews_cancels_and_switches_both_ways_without_changing_profiles(): void
    {
        $owner = $this->owner();
        $employee = TenantMembership::factory()->for($owner->tenant)->create();
        $role = $this->roleFor($employee, Key::CertificatesApprove);
        $page = Livewire::test(TeamSettings::class)->call('selectTab', 'technical')
            ->assertSee('Critério de aprovação de certificados')->assertSee('Por perfil de acesso')->assertSee('Por serviço')
            ->assertSee('Conceder autorização')->assertDontSee('Gerenciar perfis')
            ->mountAction('changeApprovalMode', ['mode' => 'profile'])
            ->assertSet('approvalImpact.professionals', 2)->assertSet('approvalImpact.approvals', 0)
            ->assertMountedActionModalSee(['Mudar para aprovação por perfil de acesso?', '2 profissionais ativos', 'Não há documentos aprovados'])
            ->unmountAction()->assertSee('Conceder autorização');
        $this->assertFalse($owner->tenant->fresh()->usesProfileCertificateApproval());

        $page->callAction('changeApprovalMode', arguments: ['mode' => 'profile'])->assertHasNoActionErrors()
            ->assertDontSee('Conceder autorização')->assertSee('Gerenciar perfis')
            ->assertActionDoesNotExist(TestAction::make('grant')->table())
            ->call('selectTab', 'roles')->mountAction(TestAction::make('editRole')->table($role))
            ->assertSchemaStateSet(['permissions' => [Key::CertificatesApprove->value]])
            ->assertFormFieldExists('permissions', fn (CheckboxList $field) => $field->getDescription(Key::CertificatesApprove->value) === Key::CertificatesApprove->description(true))
            ->unmountAction();
        $this->assertTrue($owner->tenant->fresh()->usesProfileCertificateApproval());

        $page->call('selectTab', 'technical')
            ->mountAction('changeApprovalMode', ['mode' => 'service'])
            ->assertMountedActionModalSee(['Mudar para aprovação por serviço?', 'autorização técnica vigente'])
            ->callMountedAction()->assertHasNoActionErrors()
            ->assertSee('Conceder autorização')->assertDontSee('Gerenciar perfis');
        $this->assertFalse($owner->tenant->fresh()->usesProfileCertificateApproval());
    }

    public function test_changed_impact_requires_the_owner_to_confirm_again(): void
    {
        $owner = $this->owner();
        $page = Livewire::test(TeamSettings::class)->call('selectTab', 'technical')
            ->mountAction('changeApprovalMode', ['mode' => 'profile'])
            ->assertSet('approvalImpact.professionals', 1);
        $this->roleFor(TenantMembership::factory()->for($owner->tenant)->create(), Key::CertificatesApprove);
        $page->callMountedAction()->assertNotified('Confira o critério de aprovação')->assertSee('Conceder autorização');
        $this->assertFalse($owner->tenant->fresh()->usesProfileCertificateApproval());
    }

    public function test_technical_manager_sees_the_current_criterion_without_a_selector_or_role_link(): void
    {
        $manager = TenantMembership::factory()->create();
        $this->signIn($manager);
        $this->roleFor($manager, Key::TechnicalAuthorizationsManage);
        Livewire::test(TeamSettings::class)->assertSet('tab', 'technical')
            ->assertSee('Por perfil de acesso')->assertSee('Somente o proprietário em acesso total')
            ->assertDontSee('id="approval-mode"', false)->assertDontSee('Gerenciar perfis')
            ->assertDontSee('Conceder autorização')->assertActionHidden('changeApprovalMode');
    }

    public function test_owner_acting_as_a_manager_cannot_switch_the_criterion(): void
    {
        $owner = $this->owner();
        $profile = $this->roleWith([Key::TechnicalAuthorizationsManage, Key::RolesManage]);
        app(SwitchActingMode::class)->execute($owner->user, $profile->id, app(TenantContext::class)->modeStamp());
        Livewire::test(TeamSettings::class)->call('selectTab', 'technical')
            ->assertSee('Por serviço')->assertSee('Conceder autorização')
            ->assertDontSee('id="approval-mode"', false)->assertActionHidden('changeApprovalMode');
    }

    #[TestWith([1440])]
    #[TestWith([390])]
    public function test_approval_selector_and_confirmation_with_keyboard(int $width): void
    {
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $owner = $this->owner();
        $this->withCredentials()->withCookie(session()->getName(), session()->getId());
        $url = '/app/'.$owner->tenant->slug.'/settings/users';
        $input = new InputStream;
        $input->write(json_encode($this->get($url)->assertOk()->getContent(), JSON_THROW_ON_ERROR)."\n");
        $browser = new Process(['node', base_path('tests/Browser/approval-mode.cjs'), (string) $width], base_path(),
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
                $body = $this->postJson(app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertOk()->getContent();
                $input->write($body."\n");
            }
        });
        $this->assertTrue($browser->isSuccessful(), $browser->getErrorOutput());
        $this->assertTrue($owner->tenant->fresh()->usesProfileCertificateApproval());
    }
}
