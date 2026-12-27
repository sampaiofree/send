<?php

namespace Tests\Feature\Filament;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Company\UpdateCompanySettings;
use App\Actions\Company\UpdateProposalDefaults;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\ServiceCases\TransitionCases;
use App\Enums\PermissionKey;
use App\Filament\Admin\Resources\TenantResource\Pages\ListTenants;
use App\Filament\Pages\CompanySettings;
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
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;

class FeedbackTest extends AuthorizationTestCase
{
    private function companyMember(): TenantMembership
    {
        $tenant = Tenant::factory()->create(['slug' => 'empresa-feedback-test']);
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
        $member = $this->companyMember();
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
        $member = $this->companyMember();
        $this->roleFor($member, PermissionKey::UsersManage, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::ProposalsManage, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert);
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));

        $base = '/app/'.$member->tenant->slug;
        $fixtures = [];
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
        $service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $source = $requests->save($member->user, ['customer_id' => $customer->id, 'items' => [[
            'description' => 'Conferir pressão', 'quantity' => 2, 'asset_type_id' => $type->id,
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

    public function test_proposal_defaults_page_preserves_existing_defaults_and_saves_independently_from_company_settings(): void
    {
        $member = $this->companyMember();
        TenantSetting::firstOrCreate([])->update(['document_defaults' => [
            'footer' => 'Rodapé', 'technical_scope' => 'Técnica anterior', 'conditions' => 'Geral anterior',
        ]]);
        $company = Livewire::test(CompanySettings::class)
            ->assertDontSee('Condições técnicas para realização dos serviços')
            ->assertDontSee('Configurações documentais')
            ->assertDontSee('Rodapé padrão')
            ->assertFormFieldDoesNotExist('document_defaults.footer');
        $this->assertArrayNotHasKey('document_defaults', $company->get('data'));
        $form = Livewire::test(ProposalDefaults::class)
            ->assertSeeInOrder(['Condições técnicas para realização dos serviços', 'Condições gerais', 'Salvar padrões'])
            ->assertSet('data.technical_scope', 'Técnica anterior')->assertSet('data.general_conditions', 'Geral anterior')
            ->assertDontSee('Rodapé padrão')->assertDontSee('Razão social')
            ->fillForm(['technical_scope' => str_repeat('A', 10001), 'general_conditions' => str_repeat('B', 10001)])
            ->call('save')->assertHasFormErrors(['technical_scope', 'general_conditions'])->assertNotDispatched('refresh-sidebar');
        $this->assertSame('Geral anterior', TenantSetting::proposalDefaults()['general_conditions']);
        $form->fillForm(['technical_scope' => 'Acesso à bancada', 'general_conditions' => 'Prazo acordado'])
            ->call('save')->assertHasNoFormErrors()->assertNotified('Padrões da proposta salvos')
            ->assertDispatched('refresh-sidebar')->assertDontSee('data-settings-callout="proposal"', false);
        $this->assertDatabaseHas('activity_logs', ['tenant_id' => $member->tenant_id, 'action' => 'company.proposal_defaults_updated']);
        $this->assertSame('Rodapé', TenantSetting::sole()->document_defaults['footer']);
        $company->fillForm(['trade_name' => 'Empresa atualizada'])
            ->set('data.document_defaults.footer', 'Rodapé alterado')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('Empresa atualizada', $member->tenant->fresh()->trade_name);
        Livewire::test(ProposalDefaults::class)
            ->assertSet('data.technical_scope', 'Acesso à bancada')
            ->assertSet('data.general_conditions', 'Prazo acordado')
            ->fillForm(['technical_scope' => null, 'general_conditions' => null])
            ->call('save')->assertHasNoFormErrors()->assertDispatched('refresh-sidebar')
            ->assertSee('data-settings-callout="proposal"', false);
        $this->assertSame(['technical_scope' => null, 'general_conditions' => null], TenantSetting::proposalDefaults());
        $this->assertSame('Rodapé', TenantSetting::sole()->document_defaults['footer']);
    }

    public function test_proposal_defaults_navigation_and_writes_follow_the_active_membership(): void
    {
        $manager = $this->companyMember();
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

    public function test_company_form_omits_and_preserves_the_accreditation_profile(): void
    {
        $member = $this->companyMember();
        $settings = TenantSetting::firstOrCreate([]);
        $settings->update(['accreditation_profile' => [
            'organization' => 'Organismo fictício',
            'identifier' => 'LAB-123',
            'responsible_name' => 'Responsável fictício',
            'responsible_registration' => 'REG-123',
            'reference' => 'Referência interna',
            'approved_text' => 'Texto de exemplo',
        ]]);
        $profile = $settings->refresh()->accreditation_profile;

        $form = Livewire::test(CompanySettings::class)
            ->assertDontSee('Acreditação e responsabilidade técnica');
        $this->assertArrayNotHasKey('accreditation_profile', $form->get('data'));
        foreach (array_keys($profile) as $field) {
            $form->assertFormFieldDoesNotExist("accreditation_profile.{$field}");
        }

        $form->set('data.accreditation_profile', ['identifier' => 'Alterado'])
            ->set('data.phone', '11999990000')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('11999990000', $member->tenant->fresh()->phone);
        $this->assertSame($profile, $settings->refresh()->accreditation_profile);
    }

    public function test_company_state_registration_can_be_saved_and_cleared(): void
    {
        $member = $this->companyMember();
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

    public function test_company_masks_accept_numeric_and_alphanumeric_cnpj_and_keep_initial_zeros(): void
    {
        $member = $this->companyMember();
        $form = Livewire::test(CompanySettings::class)->fillForm([
            'tax_id' => '12.abc.345/01de-35', 'state_registration' => 'P-01100424.3/002',
            'phone' => '+55 (11) 91234-5678', 'email' => 'atendimento+sp@empresa.example',
            'address' => ['country' => 'Brasil', 'state' => 'São Paulo', 'postal_code' => '01001-000'],
        ])->call('save')->assertHasNoFormErrors();
        $company = $member->tenant->fresh();
        $this->assertSame('12ABC34501DE35', $company->tax_id);
        $this->assertSame('P-01100424.3/002', $company->state_registration);
        $this->assertSame('11912345678', $company->phone);
        $this->assertSame('01001000', $company->address['postal_code']);
        $this->assertSame('atendimento+sp@empresa.example', $company->email);

        $form->fillForm([
            'tax_id' => '12345678000195', 'phone' => '(11) 3456-7890', 'state_registration' => '000000-01',
            'address' => ['country' => 'BR', 'state' => 'ba', 'postal_code' => '40000000'],
        ])->call('save')->assertHasNoFormErrors();
        $this->assertSame('12345678000195', $company->refresh()->tax_id);
        $this->assertSame('1134567890', $company->phone);
        $this->assertSame('000000-01', $company->state_registration);
        $form->fillForm(['tax_id' => null, 'phone' => null, 'address' => ['postal_code' => null]])
            ->call('save')->assertHasNoFormErrors();
        $this->assertNull($company->refresh()->tax_id);
        $this->assertNull($company->phone);
        $this->assertNull($company->address['postal_code']);
    }

    public function test_company_rejects_bad_masks_and_wrong_check_digits_without_partial_writes(): void
    {
        $member = $this->companyMember();
        $form = Livewire::test(CompanySettings::class)->fillForm([
            'legal_name' => 'Alteração pendente', 'tax_id' => '12.345.678/0001-90', 'phone' => '(00) 91234-5678',
            'state_registration' => '123456789', 'website' => 'intranet',
            'address' => ['country' => 'BRA', 'state' => 'SP', 'postal_code' => '01001-00'],
        ])->call('save')->assertHasFormErrors(['tax_id', 'phone', 'state_registration', 'website', 'address.postal_code'])
            ->assertSet('data.legal_name', 'Alteração pendente')->assertNotNotified('Configurações salvas');
        $form->fillForm(['tax_id' => '12.ABC.345/01DE-36', 'state_registration' => 'ISENTO', 'email' => 'contato@local'])
            ->call('save')->assertHasFormErrors(['tax_id', 'state_registration', 'email']);
        $form->fillForm(['tax_id' => '...', 'phone' => '+55 011 3456-7890', 'email' => 'contato@example.test'])
            ->call('save')->assertHasFormErrors(['tax_id', 'phone']);
        $form->fillForm(['address' => ['country' => 'Canadá'], 'phone' => 'ABC-123'])
            ->call('save')->assertHasFormErrors(['phone']);
        $this->assertNotSame('Alteração pendente', $member->tenant->fresh()->legal_name);
        $this->assertDatabaseMissing('activity_logs', ['tenant_id' => $member->tenant_id, 'action' => 'company.settings_updated']);
    }

    public function test_company_action_revalidates_masks_and_uses_the_authorized_company(): void
    {
        $member = $this->companyMember();
        $other = TenantMembership::factory()->for($member->user)->create();
        $member->tenant->update(['address' => ['state' => 'MG']]);
        $action = app(UpdateCompanySettings::class);
        $base = ['legal_name' => 'Empresa fictícia', 'timezone' => 'UTC', 'tenant_id' => $other->tenant_id];
        try {
            $action->execute($member->user, $base + [
                'tax_id' => '00000000000000', 'phone' => '11A912345678', 'state_registration' => '123.456.789.012',
                'email' => 'sem-arroba', 'website' => 'contato@empresa.example',
            ]);
            $this->fail('Invalid company data accepted');
        } catch (ValidationException $failure) {
            $this->assertEqualsCanonicalizing(['tax_id', 'phone', 'state_registration', 'email', 'website'], array_keys($failure->errors()));
        }
        $action->execute($member->user, $base + ['state_registration' => '001.002.003/0001']);
        $this->assertSame('001.002.003/0001', $member->tenant->fresh()->state_registration);
        $this->assertNull($other->tenant->fresh()->state_registration);
        $this->activate($other);
        $this->assertDenied(fn () => $action->execute($other->user, $base));
    }

    public function test_company_masks_preserve_unedited_legacy_data_and_allow_foreign_postal_codes(): void
    {
        $member = $this->companyMember();
        $legacy = ['tax_id' => '12345678000190', 'phone' => '(11) 3456-7890', 'state_registration' => '0012345',
            'address' => ['country' => 'Brasil', 'state' => 'SP', 'postal_code' => '01001-000']];
        $member->tenant->update($legacy);
        $action = app(UpdateCompanySettings::class);
        $base = ['legal_name' => 'Outro nome', 'timezone' => 'UTC'];
        $action->execute($member->user, $base + [
            'tax_id' => '12.345.678/0001-90', 'phone' => '1134567890', 'state_registration' => '001.234-5',
            'address' => ['country' => 'Brasil', 'state' => 'SP', 'postal_code' => '01001000'],
        ]);
        $company = $member->tenant->fresh();
        $this->assertSame('Outro nome', $company->legal_name);
        $this->assertEquals($legacy, $company->only(array_keys($legacy)));
        $action->execute($member->user, $base + [
            'phone' => '+44 20 7946 0000', 'address' => ['country' => 'Reino Unido', 'postal_code' => 'SW1A 1AA'],
        ]);
        $this->assertSame('+44 20 7946 0000', $company->refresh()->phone);
        $this->assertSame('SW1A 1AA', $company->address['postal_code']);
    }

    public function test_company_website_is_optional_and_only_accepts_web_addresses(): void
    {
        $member = $this->companyMember();
        $form = Livewire::test(CompanySettings::class)
            ->assertSeeInOrder(['Telefone', 'Site da empresa', 'Fuso horário'])
            ->fillForm(['website' => 'www.empresa.example/contato'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('https://www.empresa.example/contato', $member->tenant->fresh()->website);

        foreach (['endereço inválido', 'mailto:contato@empresa.example', 'ftp://empresa.example', 'https://', 'https://empresa.example:99999', 'http://-empresa.example'] as $invalid) {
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
        $this->companyMember();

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
            ->fillForm(['owner_name' => 'Ana', 'owner_email' => 'ana@example.test', 'slug' => 'login', 'legal_name' => 'Nome preservado', 'timezone' => 'America/Sao_Paulo'])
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
