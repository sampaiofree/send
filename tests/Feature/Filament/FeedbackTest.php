<?php

namespace Tests\Feature\Filament;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Company\UpdateProposalDefaults;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\ServiceCases\TransitionCases;
use App\Enums\PermissionKey;
use App\Filament\Admin\Resources\TenantResource\Pages\ListTenants;
use App\Filament\Pages\CompanySettings;
use App\Filament\Pages\Preview\InterfaceStates;
use App\Filament\Pages\ProposalDefaults;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantSetting;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\VerticalAlignment;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;

class FeedbackTest extends AuthorizationTestCase
{
    private function previewMember(): TenantMembership
    {
        $tenant = Tenant::factory()->create(['slug' => 'ui-preview-feedback-test']);
        $member = TenantMembership::factory()->for($tenant)->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CompanyManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($tenant);

        return $member;
    }

    public function test_native_notification_defaults_and_confirmation_colors(): void
    {
        foreach (['success' => 4000, 'danger' => 'persistent', 'warning' => 'persistent', 'info' => 4000] as $status => $duration) {
            $notification = Notification::make()->status($status)->title('Amostra');
            $this->assertSame($duration, $notification->getDuration());
            $this->assertSame($status, $notification->getColor());
            $this->assertSame($status, $notification->getIconColor());
            $this->assertNotNull($notification->getIcon());
        }
        $this->assertSame(4000, Notification::make()->warning()->seconds(4)->getDuration());
        $this->assertSame(Alignment::Right, Notifications::$alignment);
        $this->assertSame(VerticalAlignment::Start, Notifications::$verticalAlignment);

        foreach (['danger' => 'danger', 'success' => 'primary', 'gray' => 'primary'] as $color => $expected) {
            $action = Action::make('example')->color($color)->requiresConfirmation();
            $this->assertSame($expected, $action->getModalSubmitAction()->getColor());
            $this->assertSame('gray', $action->getModalCancelAction()->getColor());
            $this->assertSame(Alignment::Center, $action->getModalAlignment());
        }
    }

    public function test_only_pages_with_unsaved_data_protection_offer_the_discard_dialog(): void
    {
        $member = $this->previewMember();
        $this->roleFor($member, PermissionKey::CustomersManage);
        $base = '/app/'.$member->tenant->slug;

        $this->get($base.'/customers/create')->assertOk()
            ->assertSee('data-cancel-form', false)
            ->assertSee('id="discard-changes"', false)
            ->assertSeeInOrder(['Descartar alterações?', 'Continuar editando', 'Descartar e sair']);

        $this->get($base.'/settings/company')->assertOk()
            ->assertSee('id="discard-changes"', false);
        $this->get($base.'/customers')->assertOk()
            ->assertDontSee('id="discard-changes"', false);

        $cancel = Action::make('sample')->requiresConfirmation()->getModalCancelAction();
        $this->assertArrayNotHasKey('data-cancel-form', $cancel->getExtraAttributes());
    }

    public function test_discard_confirmation_remains_valid_during_slow_browser_navigation(): void
    {
        $member = $this->previewMember();
        $this->roleFor($member, PermissionKey::UsersManage, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::ProposalsManage, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert);
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));

        $base = '/app/'.$member->tenant->slug;
        $fixtures = ['preview' => $this->get($base.'/preview/formulario')->assertOk()->getContent()];
        Livewire::flushState();
        $fixtures['company'] = $this->get($base.'/settings/company')->assertOk()->assertDontSee('Política comercial')->assertDontSee('Exigir proposta aprovada')->getContent();
        Livewire::flushState();
        $fixtures['proposalDefaults'] = $this->get($base.'/settings/proposal-defaults')->assertOk()->getContent();
        Livewire::flushState();
        $fixtures['customer'] = $this->get($base.'/customers/create')->assertOk()->getContent();
        Livewire::flushState();
        $fixtures['request'] = $this->get($base.'/customer-requests/create')->assertOk()->getContent();
        Livewire::flushState();
        $this->activate($member);
        $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente fictício']);
        $requests = app(ManageCustomerRequests::class);
        $service = Service::factory()->create(['active' => true, 'name' => 'Calibração', 'default_classification' => 'non_accredited']);
        $service->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '150.00']);
        $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Manômetro digital', 'active' => true, 'fields' => []]);
        $source = $requests->save($member->user, ['customer_id' => $customer->id, 'items' => [[
            'description' => 'Conferir pressão', 'quantity' => 2, 'asset_type_id' => $type->id, 'tag' => 'MED-01',
            'service_id' => $service->id, 'negotiated_price' => '130.00', 'notes' => 'Urgente',
        ]]]);
        $fixtures['summary'] = $this->get($base.'/customer-requests/'.$source->id)->assertOk()->getContent();
        Livewire::flushState();
        $fixtures['pricing'] = $this->get($base.'/customer-requests/'.$source->id.'/edit')->assertOk()->getContent();
        Livewire::flushState();
        $this->activate($member);
        $requests->submit($member->user, $source, 1);
        $fixtures['proposal'] = $this->get($base.'/proposals/create?source_request='.$source->id)->assertOk()->getContent();
        Livewire::flushState();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::NumberingManage);
        app(TransitionCases::class)->execute($member->user, ['initial_counter' => 100, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1], true);
        $fixtures['newCase'] = $this->get($base.'/customer-requests/create')->assertOk()->assertSee('Novo atendimento')->getContent();

        $process = new Process(
            ['node', base_path('tests/Browser/discard-changes.cjs')],
            base_path(),
            config('documents.chrome_path') ? ['PUPPETEER_EXECUTABLE_PATH' => config('documents.chrome_path')] : null,
            json_encode($fixtures, JSON_THROW_ON_ERROR),
            60,
        );
        $process->run();

        $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
    }

    public function test_preview_notifications_and_field_errors_preserve_values(): void
    {
        $this->previewMember();
        foreach (['success' => 'Operação concluída', 'danger' => 'Não foi possível concluir', 'warning' => 'Revisão necessária', 'info' => 'Informação atualizada'] as $status => $title) {
            Livewire::test(InterfaceStates::class)->call('notification', $status)->assertNotified($title);
        }

        Livewire::test(InterfaceStates::class)
            ->fillForm(['name' => 'Nome preservado', 'email' => ''])
            ->call('validateSample')->assertHasFormErrors(['email' => 'required'])
            ->assertSet('data.name', 'Nome preservado')
            ->assertNotNotified('Dados validados')
            ->fillForm(['email' => 'demo@example.test'])
            ->call('validateSample')->assertHasNoFormErrors()->assertNotified('Dados validados');

        Livewire::test(InterfaceStates::class)
            ->callAction('activateSample')->assertNotified('Amostra ativada');
        Livewire::test(InterfaceStates::class)
            ->callAction('removeSample')->assertNotified('Amostra removida');
    }

    public function test_proposal_defaults_page_preserves_existing_defaults_and_saves_independently_from_company_settings(): void
    {
        $member = $this->previewMember();
        TenantSetting::firstOrCreate([])->update(['document_defaults' => [
            'footer' => 'Rodapé', 'technical_scope' => 'Técnica anterior', 'conditions' => 'Geral anterior',
        ]]);
        $company = Livewire::test(CompanySettings::class)
            ->assertDontSee('Condições técnicas para realização dos serviços')
            ->assertSet('data.document_defaults', ['footer' => 'Rodapé']);
        $form = Livewire::test(ProposalDefaults::class)
            ->assertSeeInOrder(['Condições técnicas para realização dos serviços', 'Condições gerais', 'Salvar padrões'])
            ->assertSet('data.technical_scope', 'Técnica anterior')->assertSet('data.general_conditions', 'Geral anterior')
            ->assertDontSee('Rodapé padrão')->assertDontSee('Razão social')
            ->fillForm(['technical_scope' => str_repeat('A', 10001), 'general_conditions' => str_repeat('B', 10001)])
            ->call('save')->assertHasFormErrors(['technical_scope', 'general_conditions']);
        $this->assertSame('Geral anterior', TenantSetting::proposalDefaults()['general_conditions']);
        $form->fillForm(['technical_scope' => 'Acesso à bancada', 'general_conditions' => 'Prazo acordado'])
            ->call('save')->assertHasNoFormErrors()->assertNotified('Padrões da proposta salvos');
        $this->assertDatabaseHas('activity_logs', ['tenant_id' => $member->tenant_id, 'action' => 'company.proposal_defaults_updated']);
        $this->assertSame('Rodapé', TenantSetting::sole()->document_defaults['footer']);
        $company->set('data.document_defaults.footer', 'Rodapé atualizado')->call('save')->assertHasNoFormErrors();
        Livewire::test(ProposalDefaults::class)
            ->assertSet('data.technical_scope', 'Acesso à bancada')
            ->assertSet('data.general_conditions', 'Prazo acordado')
            ->fillForm(['technical_scope' => null, 'general_conditions' => null])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(['technical_scope' => null, 'general_conditions' => null], TenantSetting::proposalDefaults());
        $this->assertSame('Rodapé atualizado', TenantSetting::sole()->document_defaults['footer']);
    }

    public function test_proposal_defaults_navigation_and_writes_follow_the_active_membership(): void
    {
        $manager = $this->previewMember();
        $other = TenantMembership::factory()->for($manager->user)->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::ProposalsManage);
        $this->activate($manager);
        $save = app(UpdateProposalDefaults::class);
        $input = ['technical_scope' => 'Texto privado', 'general_conditions' => 'Geral', 'tenant_id' => $other->tenant_id];
        $save->execute($manager->user, $input);
        $this->assertSame('Texto privado', TenantSetting::proposalDefaults()['technical_scope']);
        $this->get('/app/'.$manager->tenant->slug.'/settings/proposal-defaults')->assertOk()
            ->assertSee('id="discard-changes"', false)->assertSee('Texto privado');
        $this->get('/app/'.$other->tenant->slug)->assertOk()->assertDontSee('/settings/proposal-defaults');
        $this->get('/app/'.$other->tenant->slug.'/settings/proposal-defaults')->assertForbidden();
        $this->activate($other);
        $this->assertNull(TenantSetting::proposalDefaults()['technical_scope']);
        $this->assertDenied(fn () => $save->execute($other->user, $input));
    }

    public function test_company_state_registration_can_be_saved_and_cleared(): void
    {
        $member = $this->previewMember();
        $form = Livewire::test(CompanySettings::class)
            ->assertSeeInOrder(['CNPJ', 'Inscrição Estadual', 'E-mail'])
            ->fillForm(['state_registration' => str_repeat('1', 21)])
            ->call('save')->assertHasFormErrors(['state_registration'])
            ->fillForm(['state_registration' => '000.123-4'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('000.123-4', $member->tenant->fresh()->state_registration);
        $form->fillForm(['state_registration' => '   '])->call('save')->assertHasNoFormErrors();
        $this->assertNull($member->tenant->fresh()->state_registration);
    }

    public function test_company_website_is_optional_and_only_accepts_web_addresses(): void
    {
        $member = $this->previewMember();
        $form = Livewire::test(CompanySettings::class)
            ->assertSeeInOrder(['Telefone', 'Site da empresa', 'Fuso horário'])
            ->fillForm(['website' => 'www.empresa.example/contato'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('https://www.empresa.example/contato', $member->tenant->fresh()->website);

        foreach (['endereço inválido', 'mailto:contato@empresa.example', 'ftp://empresa.example'] as $invalid) {
            $form->fillForm(['website' => $invalid])->call('save')
                ->assertHasFormErrors(['website'])->assertSet('data.website', $invalid);
        }
        $this->assertSame('https://www.empresa.example/contato', $member->tenant->fresh()->website);
        $form->fillForm(['website' => 'http://empresa.example'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('http://empresa.example', $member->tenant->fresh()->website);
        $form->fillForm(['website' => '  '])->call('save')->assertHasNoFormErrors();
        $this->assertNull($member->tenant->fresh()->website);
    }

    public function test_company_domain_validation_appears_at_original_field(): void
    {
        $this->previewMember();

        Livewire::test(CompanySettings::class)
            ->fillForm(['tax_id' => '!inválido!', 'legal_name' => 'Nome mantido'])
            ->call('save')->assertHasFormErrors(['tax_id'])
            ->assertSet('data.legal_name', 'Nome mantido')
            ->assertNotNotified('Configurações salvas');
    }

    public function test_platform_action_domain_validation_preserves_drawer_data(): void
    {
        $operator = User::factory()->platformAdmin()->create();
        $this->actingAs($operator, 'platform');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListTenants::class)->mountAction('createTenant')
            ->fillForm(['slug' => 'ui-preview-reservado', 'legal_name' => 'Nome preservado', 'timezone' => 'America/Sao_Paulo'])
            ->callMountedAction()->assertHasActionErrors(['slug'])
            ->assertSet('mountedActions.0.data.legal_name', 'Nome preservado')
            ->assertNotNotified('Empresa cadastrada');
    }

    public function test_technical_errors_are_hidden_even_with_debug_enabled(): void
    {
        config(['app.debug' => true]);
        Route::get('/app/feedback-test-error', fn () => throw new \RuntimeException('SQLSTATE secret test detail'));

        $this->withHeader('X-Livewire', 'true')->get('/app/feedback-test-error')
            ->assertStatus(500)->assertJson(['message' => 'Não foi possível concluir a operação.'])
            ->assertDontSee('SQLSTATE secret test detail');
        $this->flushHeaders();
        $this->get('/app/feedback-test-error')->assertStatus(500)
            ->assertSee('Não foi possível concluir')->assertDontSee('SQLSTATE secret test detail');
    }

    public function test_invitation_validation_preserves_safe_email_without_echoing_credentials(): void
    {
        $this->post('/administrator-access', [
            'email' => 'pessoa@example.test',
            'token' => str_repeat('a', 64),
            'password' => 'secret-password',
            'password_confirmation' => 'different-password',
        ])->assertUnprocessable()->assertSee('password_confirmation-error')
            ->assertSee('pessoa@example.test')->assertDontSee('secret-password')
            ->assertDontSee(str_repeat('a', 64));
    }
}
