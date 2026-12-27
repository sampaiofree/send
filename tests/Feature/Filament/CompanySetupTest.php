<?php

namespace Tests\Feature\Filament;

use App\Enums\PermissionKey;
use App\Filament\Pages\Overview;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceCaseResource\Pages\ListServiceCases;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Numbering\NumberingDefaults;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;

class CompanySetupTest extends AuthorizationTestCase
{
    private function member(array $permissions, array $overrides = []): TenantMembership
    {
        config(['filesystems.private_disk' => 's3']);
        Storage::fake('s3');
        $tenant = Tenant::factory()->create($overrides + [
            'setup_required_since' => now(), 'service_case_format' => NumberingDefaults::SERVICE_CASE,
            'numbering_confirmed_at' => now(), 'legal_name' => 'Laboratório Exemplo',
            'tax_id' => '12345678000195', 'email' => 'contato@example.test', 'phone' => '1133334444',
            'address' => [
                'street' => 'Praça da Sé', 'number' => '1', 'district' => 'Sé',
                'city' => 'São Paulo', 'state' => 'SP', 'postal_code' => '01001000', 'country' => 'Brasil',
            ],
        ]);
        $member = TenantMembership::factory()->for($tenant)->for(User::factory()->state(['name' => 'Marina Silva']))->create();
        $this->activate($member);
        $this->roleFor($member, ...$permissions);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($tenant);

        return $member;
    }

    private function manager(array $overrides = []): TenantMembership
    {
        return $this->member([
            PermissionKey::CompanyManage, PermissionKey::NumberingManage, PermissionKey::ServicesManage,
            PermissionKey::AssetTypesManage, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage,
            PermissionKey::ProposalsManage,
        ], $overrides);
    }

    private function addService(): void
    {
        Service::factory()->create([
            'active' => true, 'execution_modes' => 'field', 'default_classification' => 'non_accredited',
            'requires_asset' => false, 'compatibility_mode' => 'all',
        ]);
    }

    public function test_setup_blocks_authorized_shortcuts_and_direct_links_until_ready(): void
    {
        $member = $this->manager();
        $this->addService();
        $overview = Overview::getUrl();
        $request = CustomerRequestResource::getUrl('create');
        $proposal = ProposalResource::getUrl('create');

        $this->get($request)->assertRedirect($overview);
        $this->get($proposal)->assertRedirect($overview);
        $this->activate($member);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        Livewire::test(ListServiceCases::class)->assertActionDisabled('start')->assertSee('Ver configuração inicial');
        Livewire::test(Overview::class)
            ->assertSeeHtml('data-company-setup="pending"')->assertSee('Verificar novamente')
            ->assertActionDisabled('newRequest')->assertSee('Recomendações opcionais')
            ->callAction('checkStorage')->assertNotified('Armazenamento verificado')
            ->assertSeeHtml('data-company-setup="ready"')->assertActionEnabled('newRequest')
            ->assertSee('Padrões da proposta')->assertSee('Comunicações');
        $this->get($request)->assertOk();
        $this->get($proposal)->assertOk();
    }

    public function test_commercial_only_profile_gets_guidance_and_cannot_change_setup(): void
    {
        $this->member([PermissionKey::ProposalsManage]);
        Livewire::test(Overview::class)->assertActionDisabled('newRequest')
            ->assertSee('Peça ao administrador')->assertDontSee('Armazenamento privado')
            ->assertDontSee('Numeração de documentos')->assertDontSee('Verificar novamente');
        Livewire::test(ListServiceCases::class)->assertActionDisabled('start');
        $overview = Overview::getUrl();
        $request = CustomerRequestResource::getUrl('create');
        $this->get(ProposalResource::getUrl('create'))->assertRedirect($overview);
        $this->get($request)->assertForbidden();
    }

    public function test_limited_manager_sees_only_their_own_checklist_steps(): void
    {
        $this->member([PermissionKey::ServicesManage]);
        Livewire::test(Overview::class)->assertSeeHtml('data-setup-step="services"')
            ->assertDontSeeHtml('data-setup-step="numbering"')->assertDontSeeHtml('data-setup-step="storage"')
            ->assertDontSee('Verificar novamente')->assertDontSee('Recomendações opcionais')
            ->assertSee('etapas fora do seu perfil');
    }

    public function test_unmarked_company_keeps_direct_proposal_access(): void
    {
        $this->member([PermissionKey::ProposalsManage], ['setup_required_since' => null]);
        Livewire::test(Overview::class)->assertDontSeeHtml('data-company-setup')
            ->assertActionEnabled('newRequest')->assertActionHasUrl('newRequest', ProposalResource::getUrl('create'));
        $this->get(ProposalResource::getUrl('create'))->assertOk();
    }

    public function test_setup_progress_and_keyboard_navigation_on_desktop_and_mobile(): void
    {
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $member = $this->manager(['tax_id' => null, 'numbering_confirmed_at' => null]);
        $url = Overview::getUrl();
        $pages = ['pending' => $this->get($url)->assertOk()
            ->assertSee('Etapas concluídas · 0 de 5')->assertSee('Aguardando a definição dos serviços.')
            ->getContent()];
        $member->tenant->forceFill(['tax_id' => '12345678000195', 'numbering_confirmed_at' => now()])->saveOrFail();
        $this->activate($member);
        $this->addService();
        config(['filesystems.private_disk' => 'private']);
        Storage::fake('private');
        Livewire::flushState();
        $pages['ready'] = $this->get($url)->assertOk()
            ->assertSee('Etapas concluídas · 5 de 5')->assertDontSee('Aguardando a definição dos serviços.')
            ->getContent();

        $input = new InputStream;
        $input->write(json_encode($pages, JSON_THROW_ON_ERROR)."\n");
        $browser = new Process(['node', base_path('tests/Browser/company-setup.cjs')], base_path(),
            config('documents.chrome_path') ? ['PUPPETEER_EXECUTABLE_PATH' => config('documents.chrome_path')] : null,
            $input);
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
                $response = $this->postJson(app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertOk();
                $input->write($response->getContent()."\n");
            }
        });
        $this->assertTrue($browser->isSuccessful(), $browser->getErrorOutput());
    }
}
