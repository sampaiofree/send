<?php

namespace Tests\Feature\Customers;

use App\Actions\Authorization\SwitchActingMode;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Platform\DefineTenantOwner;
use App\Actions\Portal\ClaimCustomerPortalInvite;
use App\Actions\Portal\ManageCustomerPortal;
use App\Actions\Portal\SendPortalAccess;
use App\Enums\DeliveryStatus;
use App\Enums\PermissionKey;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\CustomerResource\Pages\CreateCustomer;
use App\Filament\Resources\CustomerResource\Pages\EditCustomer;
use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Filament\Resources\CustomerResource\Pages\ViewCustomer;
use App\Filament\Resources\CustomerResource\RelationManagers\ContactsRelationManager;
use App\Filament\Resources\CustomerResource\RelationManagers\LocationsRelationManager;
use App\Models\Customer;
use App\Models\TenantIntegration;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Integrations\CommercialChait;
use App\Services\Integrations\ProbeProcess;
use App\Services\Tenancy\TenantContext;
use Dom\HTMLDocument;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;

class CustomerInterfaceTest extends AuthorizationTestCase
{
    private function signIn(TenantMembership $member): void
    {
        $this->activate($member);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
    }

    public function test_list_drawers_preserve_filters_and_map_nested_errors_before_saving(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $this->roleFor($member, PermissionKey::CustomersManage);
        $page = Livewire::test(ListCustomers::class)->searchTable('Atlântico')->filterTable('person_type', 'company')
            ->mountAction('create')->set('mountedActions.0.data.legal_name', 'Atlântico Demo')
            ->set('mountedActions.0.data.primary_address.city', 'Niterói')
            ->set('mountedActions.0.data.new_contacts.demo', ['name' => '', 'phones' => []])
            ->callMountedAction()->assertHasErrors('mountedActions.0.data.new_contacts.demo.name')
            ->assertSet('mountedActions.0.data.legal_name', 'Atlântico Demo');
        $this->assertFalse(Customer::query()->exists());
        $page->set('mountedActions.0.data.new_contacts.demo.name', '  Pessoa fictícia')
            ->callMountedAction()->assertHasNoActionErrors()->assertSet('mountedActions', [])
            ->assertSet('tableSearch', 'Atlântico')->assertSet('tableFilters.person_type.value', 'company');
        $record = Customer::sole();
        $page->assertCanSeeTableRecords([$record])->mountAction(TestAction::make('edit')->table($record))
            ->assertFormFieldDoesNotExist('new_contacts');
        $this->assertStringContainsString('Pessoa fictícia', $page->instance()->mountedActionSchema0->toHtml());
        $page->assertSet('mountedActions.0.data.primary_address.city', 'Niterói')
            ->set('mountedActions.0.data.legal_name', '  Atlântico  Demo')
            ->set('mountedActions.0.data.notes', '0')->callMountedAction()->assertHasNoActionErrors()
            ->assertSet('mountedActions', [])->assertSet('tableSearch', 'Atlântico');
        $this->assertSame('Atlântico  Demo', $record->fresh()->legal_name);
        $this->assertSame('0', $record->fresh()->notes);
        $this->assertSame('Pessoa fictícia', $record->contacts()->sole()->name);
    }

    public function test_list_editor_links_to_empty_sections_of_the_selected_customer_without_saving(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $this->roleFor($member, PermissionKey::CustomersManage);
        $manage = app(ManageCustomers::class);
        $manage->save($member->user, null, [
            'person_type' => 'company', 'legal_name' => 'Outro cliente',
            'new_contacts' => [['name' => 'Contato de outro cliente']],
            'new_locations' => [['name' => 'Unidade de outro cliente', 'type_name' => 'Filial']],
        ]);
        $customer = $manage->save($member->user, null, [
            'person_type' => 'company', 'legal_name' => 'Oficina Fictícia', 'primary_address' => ['city' => 'Vitória'],
        ]);

        $page = Livewire::test(ListCustomers::class)->mountAction(TestAction::make('edit')->table($customer))
            ->set('mountedActions.0.data.legal_name', 'Alteração pendente');
        $drawer = HTMLDocument::createFromString($page->instance()->mountedActionSchema0->toHtml(), LIBXML_NOERROR, 'UTF-8')->body;
        $this->assertStringContainsString('Nenhum contato cadastrado', $drawer->textContent);
        $this->assertStringContainsString('Nenhuma unidade adicional', $drawer->textContent);
        $this->assertStringNotContainsString('de outro cliente', $drawer->textContent);
        foreach (['contatos', 'unidades'] as $section) {
            $url = CustomerResource::getUrl('view', ['record' => $customer, 'aba' => $section]);
            $link = $drawer->querySelector('a[target="_blank"][href="'.$url.'"]');
            $this->assertStringContainsString('Gerenciar '.$section, $link?->textContent ?? '');
        }
        $this->assertSame('Oficina Fictícia', $customer->fresh()->legal_name);
        $this->assertFalse($customer->contacts()->exists());
        $this->assertSame($customer->primary_location_id, $customer->locations()->sole()->id);
    }

    public function test_customer_form_preserves_individual_and_company_fields(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $this->roleFor($member, PermissionKey::CustomersManage);

        Livewire::test(ListCustomers::class)->mountAction('create')
            ->assertMountedActionModalSee(['Pessoa jurídica', 'Razão social', 'CNPJ', 'Endereço principal', 'Pessoas de contato'])
            ->set('mountedActions.0.data.primary_address.city', 'Vitória')
            ->set('mountedActions.0.data.person_type', 'individual')
            ->assertMountedActionModalSee(['Nome completo', 'CPF'])
            ->assertSet('mountedActions.0.data.primary_address.city', 'Vitória');
    }

    public function test_customer_view_drawer_keeps_invalid_edits_and_saves_only_the_current_profile(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $this->roleFor($member, PermissionKey::CustomersManage);
        $manage = app(ManageCustomers::class);
        $customer = $manage->save($member->user, null, [
            'person_type' => 'company', 'legal_name' => 'Oficina Fictícia',
            'phones' => [['country' => 'BR', 'number' => '11912345678']],
            'primary_address' => ['city' => 'Niterói'],
            'new_contacts' => [['name' => 'Ana Fictícia']],
            'new_locations' => [['name' => 'Unidade Norte', 'type' => 'site']],
        ]);
        $other = $manage->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente']);

        $page = Livewire::withQueryParams(['aba' => 'dados'])->test(ViewCustomer::class, ['record' => $customer->id])
            ->assertActionExists('edit', fn (Action $action) => $action->isModalSlideOver() && $action->getUrl() === null)
            ->mountAction('edit')->assertActionMounted('edit')->assertNoRedirect()
            ->assertMountedActionModalSee(['Ana Fictícia', 'Unidade Norte', 'Gerenciar contatos', 'Gerenciar unidades'])
            ->assertSet('mountedActions.0.data.legal_name', 'Oficina Fictícia')
            ->assertSet('mountedActions.0.data.primary_address.city', 'Niterói');
        $number = 'mountedActions.0.data.phones.'.array_key_first($page->get('mountedActions.0.data.phones')).'.number';
        $page->assertSet($number, '11912345678')
            ->set('mountedActions.0.data.legal_name', 'Oficina atualizada')
            ->set('mountedActions.0.data.primary_address.city', 'Rio de Janeiro')
            ->set($number, '123')->callMountedAction()->assertHasErrors($number)
            ->assertActionMounted('edit')->assertNoRedirect()
            ->assertSet('mountedActions.0.data.legal_name', 'Oficina atualizada');
        $this->assertSame('Oficina Fictícia', $customer->fresh()->legal_name);

        $page->set($number, '2133334444')
            ->set('mountedActions.0.data.customer_id', $other->id)
            ->set('mountedActions.0.data.new_contacts', [['name' => 'Contato indevido']])
            ->set('mountedActions.0.data.new_locations', [['name' => 'Unidade indevida', 'type' => 'site']])
            ->callMountedAction()->assertHasNoActionErrors()->assertNotified('Cliente atualizado')
            ->assertRedirect(CustomerResource::getUrl('view', ['record' => $customer, 'aba' => 'dados']));

        $customer->refresh();
        $this->assertSame('Oficina atualizada', $customer->legal_name);
        $this->assertSame('552133334444', $customer->phones[0]['number']);
        $this->assertSame('Rio de Janeiro', $customer->primaryLocation->address['city']);
        $this->assertSame('Ana Fictícia', $customer->contacts()->sole()->name);
        $this->assertSame('Unidade Norte', $customer->locations()->whereKeyNot($customer->primary_location_id)->sole()->name);
        $this->assertSame('Outro cliente', $other->fresh()->legal_name);
    }

    public function test_customer_view_drawer_denies_save_after_permission_is_revoked(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $role = $this->roleFor($member, PermissionKey::CustomersManage);
        $customer = app(ManageCustomers::class)->save($member->user, null, [
            'person_type' => 'individual', 'legal_name' => 'Ana Fictícia',
        ]);
        $page = Livewire::test(ViewCustomer::class, ['record' => $customer->id])
            ->mountAction('edit')->set('mountedActions.0.data.legal_name', 'Alteração indevida');
        $role->update(['active' => false]);
        $page->call('callMountedAction')->assertForbidden();
        $this->assertSame('Ana Fictícia', $customer->fresh()->legal_name);
    }

    public function test_owner_can_edit_from_contacts_only_while_their_current_mode_allows_it(): void
    {
        $owner = TenantMembership::factory()->create();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $owner->tenant, $owner->id, 'Empresa legada', 'password');
        $this->signIn($owner->refresh());
        $customer = app(ManageCustomers::class)->save($owner->user, null, [
            'person_type' => 'company', 'legal_name' => 'Empresa Fictícia',
        ]);
        $url = CustomerResource::getUrl('view', ['record' => $customer, 'aba' => 'contatos']);
        Livewire::withQueryParams(['aba' => 'contatos'])->test(ViewCustomer::class, ['record' => $customer->id])
            ->mountAction('edit')->set('mountedActions.0.data.notes', 'Cadastro revisado')
            ->callMountedAction()->assertHasNoActionErrors()->assertRedirect($url);
        $this->assertSame('Cadastro revisado', $customer->fresh()->notes);

        $restricted = $this->roleWith([PermissionKey::AssetsManage]);
        app(SwitchActingMode::class)->execute($owner->user, $restricted->id, app(TenantContext::class)->modeStamp());
        $this->get($url)->assertForbidden();
    }

    public function test_real_filament_create_edit_list_and_nested_actions(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $this->roleFor($member, PermissionKey::CustomersManage);

        Livewire::test(CreateCustomer::class)
            ->assertDontSee('Código da localização')
            ->assertSee('Razão social')->set('data.person_type', 'individual')->assertSee('Nome completo')
            ->fillForm([
                'person_type' => 'company',
                'legal_name' => 'Cliente Demo UX',
                'tax_id' => '12345678000195',
                'primary_address' => ['city' => 'Niterói', 'state' => 'RJ'],
                'new_contacts' => [['name' => 'Contato integrado']],
                'new_locations' => [['name' => 'Local integrado', 'type_name' => 'Embarcação']],
            ])->call('create')->assertHasNoFormErrors();

        $customer = Customer::query()->sole();
        $this->assertSame('Niterói', $customer->primaryLocation->address['city']);
        $this->assertSame('CLI-001', $customer->internal_code);
        $this->assertDatabaseHas('customer_contacts', ['customer_id' => $customer->id, 'name' => 'Contato integrado']);
        $this->assertDatabaseHas('customer_locations', ['customer_id' => $customer->id, 'code' => 'LOC-002']);

        Livewire::test(EditCustomer::class, ['record' => $customer->id])
            ->assertSee('Contato integrado')->assertSee('Local integrado')
            ->fillForm(['legal_name' => 'Cliente UX atualizado', 'primary_address' => ['city' => 'São Paulo']])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('São Paulo', $customer->fresh()->primaryLocation->address['city']);

        Livewire::test(ContactsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->callAction(TestAction::make('addContact')->table(), data: ['name' => 'Contato de teste', 'email' => 'demo@example.test'])
            ->assertHasNoActionErrors();
        Livewire::test(LocationsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->assertSee('Local integrado')->assertDontSee('LOC-002')->assertDontSee('Código da localização')
            ->callAction(TestAction::make('addLocation')->table(), data: ['name' => 'Unidade de teste', 'type_name' => 'Filial'])
            ->assertHasNoActionErrors();

        Livewire::test(LocationsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->callAction(TestAction::make('addLocation')->table(), data: ['name' => 'Duplicada', 'type_name' => 'Filial'])
            ->assertHasNoActionErrors();
        $this->assertDatabaseHas('customer_locations', ['customer_id' => $customer->id, 'code' => 'LOC-004']);

        Livewire::test(ListCustomers::class)
            ->searchTable('Contato de teste')->assertCanSeeTableRecords([$customer])
            ->callAction(TestAction::make('changeStatus')->table($customer))
            ->assertHasNoActionErrors();
        $this->assertFalse($customer->fresh()->active);
        Livewire::test(ListCustomers::class)->filterTable('active', '1')->assertCanNotSeeTableRecords([$customer]);
        Livewire::test(ListCustomers::class)->filterTable('active', '0')->assertCanSeeTableRecords([$customer])
            ->callAction(TestAction::make('changeStatus')->table($customer))->assertHasNoActionErrors();
        $this->assertTrue($customer->fresh()->active);
        $this->get('/app/'.$member->tenant->slug.'/customers')->assertOk();
        $this->get('/app/'.$member->tenant->slug.'/customers/'.$customer->id)->assertOk()->assertSee('Dados cadastrais');
    }

    public function test_editing_an_active_contacts_email_keeps_scope_and_offers_a_fresh_invitation(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $this->roleFor($member, PermissionKey::CustomersManage);
        $registry = app(ManageCustomers::class);
        $customer = $registry->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente do portal']);
        $contact = $registry->saveContact($member->user, $customer, null, ['name' => 'Ana Exemplo', 'email' => 'ana@example.test']);
        $token = parse_url(app(ManageCustomerPortal::class)->issue($member->user, $customer, $contact), PHP_URL_FRAGMENT);
        app(ClaimCustomerPortalInvite::class)->execute($member->tenant, $token, $contact->email, 'SenhaFicticia#2026');
        $this->signIn($member);
        $mail = $this->captureCompanyMail();
        $page = Livewire::test(ContactsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->assertTableActionVisible('portalInvite', $contact)->assertTableActionVisible('portalDisable', $contact)
            ->callTableAction('portalFull', $contact)->assertHasNoTableActionErrors()
            ->mountTableAction('editContact', $contact)
            ->assertMountedActionModalSee(['A troca de e-mail mantém as autorizações', 'Envie um novo convite'])
            ->fillForm(['email' => 'ana.nova@example.test'])->callMountedAction()->assertHasNoActionErrors()
            ->assertSee('Todos os certificados da empresa')->assertDontSee('Bloqueado')
            ->assertTableActionHidden('portalRestore', $contact)->assertTableActionVisible('portalInvite', $contact);
        $this->assertTrue((bool) $contact->refresh()->portal_full_access);
        $this->assertNull($contact->portal_revoked_at);
        $this->assertFalse($customer->portalUsers()->where('status', 'active')->exists());
        $this->assertCount(0, $mail->messages());
        $page->mountTableAction('portalInvite', $contact)
            ->assertMountedActionModalSee(['ana.nova@example.test', 'todos os certificados disponíveis', 'Cadastre um telefone válido'])
            ->assertFormFieldIsDisabled('whatsapp')
            ->callMountedAction()->assertHasNoActionErrors()->assertNotified('Envio concluído')
            ->assertSee('Convite pendente')->assertTableActionVisible('portalRevoke', $contact);
        $this->assertSame('ana.nova@example.test', $mail->messages()->sole()->getOriginalMessage()->getTo()[0]->getAddress());
    }

    public function test_portal_access_uses_the_selected_channels_and_reconfirms_the_destination(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $this->roleFor($member, PermissionKey::CustomersManage);
        $registry = app(ManageCustomers::class);
        $customer = $registry->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente de testes']);
        $ana = $registry->saveContact($member->user, $customer, null, [
            'name' => 'Ana', 'email' => 'ana@example.test', 'phones' => [['country' => 'BR', 'number' => '11998765432']],
        ]);
        $leo = $registry->saveContact($member->user, $customer, null, [
            'name' => 'Leo', 'email' => 'leo@example.test',
            'phones' => [['country' => 'BR', 'number' => '11998765433'], ['country' => 'BR', 'number' => '11998765434']],
        ]);
        $token = parse_url(app(ManageCustomerPortal::class)->issue($member->user, $customer, $leo), PHP_URL_FRAGMENT);
        app(ClaimCustomerPortalInvite::class)->execute($member->tenant, $token, $leo->email, 'SenhaFicticia#2026');
        $this->signIn($member);
        $mail = $this->captureCompanyMail();
        config(['services.chait.allowed_hosts' => ['hooks.example.com']]);
        $testedAt = now();
        (new TenantIntegration)->forceFill(['channel' => 'chait', 'configuration' => ['webhook_url' => 'https://hooks.example.com/webhooks/'.str_repeat('b', 64)],
            'enabled' => true, 'verified_at' => $testedAt, 'last_test_at' => $testedAt, 'last_test_result' => 'success'])->save();
        $this->mock(ProbeProcess::class)->shouldReceive('run')->twice()->andReturn('["8.8.8.8"]');
        $addresses = [];
        $this->mock(CommercialChait::class)->shouldReceive('send')->twice()->andReturnUsing(function ($url, $ip, $uuid, $data) use (&$addresses) {
            $addresses[] = $data['address'];
            $this->assertStringNotContainsString('#', $data['body']);

            return [DeliveryStatus::Processed, null];
        });
        $service = app(SendPortalAccess::class);
        $key = array_key_first($service->phoneOptions($member->user, $customer, $ana->refresh()));
        $numbers = array_keys($service->phoneOptions($member->user, $customer, $leo->refresh()));
        $page = Livewire::test(ContactsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->mountTableAction('portalInvite', $ana)
            ->assertMountedActionModalSee(['Enviar acesso ao portal', 'Somente o e-mail envia o convite de ativação', 'WhatsApp · Chait'])
            ->assertSchemaStateSet(['email' => true, 'whatsapp' => false])
            ->fillForm(['email' => false])->callMountedAction()->assertHasActionErrors(['email'])
            ->fillForm(['whatsapp' => true])->assertSchemaStateSet(['phone_key' => $key])
            ->assertMountedActionModalSee(['+5511998765432', 'autorizou o envio', 'modo Ativo'])
            ->callMountedAction()->assertHasActionErrors(['chait_confirm'])
            ->fillForm(['chait_confirm' => true])->callMountedAction()->assertHasNoActionErrors()->assertNotified('Envio concluído');
        $this->assertCount(0, $mail->messages());
        $this->assertFalse($customer->portalInvites()->where('customer_contact_id', $ana->id)->exists());

        $page->mountTableAction('portalInvite', $leo)
            ->assertMountedActionModalSee('Envia o link de entrada no portal.')
            ->assertMountedActionModalDontSee('convite de ativação')
            ->fillForm(['whatsapp' => true])->callMountedAction()->assertHasActionErrors(['phone_key', 'chait_confirm'])
            ->fillForm(['phone_key' => $numbers[0]])->fillForm(['chait_confirm' => true])
            ->fillForm(['phone_key' => $numbers[1]])->assertSchemaStateSet(['chait_confirm' => false])
            ->fillForm(['chait_confirm' => true])->callMountedAction()->assertHasNoActionErrors()->assertNotified('Envio concluído');
        $this->assertSame(['5511998765432', '5511998765434'], $addresses);
        $this->assertSame($leo->email, $mail->messages()->sole()->getOriginalMessage()->getTo()[0]->getAddress());
        $this->assertFalse($customer->portalInvites()->whereNull('claimed_at')->exists());
    }

    public function test_blocking_a_contact_without_a_login_requires_current_confirmation_and_explicit_restoration(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $this->roleFor($member, PermissionKey::CustomersManage);
        $registry = app(ManageCustomers::class);
        $customer = $registry->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente de contatos']);
        $contact = $registry->saveContact($member->user, $customer, null, ['name' => 'Ana Exemplo', 'email' => 'ana@example.test']);
        $page = Livewire::test(ContactsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->mountTableAction('portalDisable', $contact)
            ->assertMountedActionModalSee(['Bloquear acesso de Ana Exemplo ao portal?', 'cancela convites', 'remove todas as autorizações', 'Cancelar'])
            ->unmountAction();
        $this->assertNull($contact->refresh()->portal_revoked_at);

        $page->mountTableAction('portalDisable', $contact);
        $registry->saveContact($member->user, $customer, $contact, ['name' => 'Ana Exemplo', 'email' => 'ana.nova@example.test']);
        $page->callMountedAction()->assertNotified('O acesso mudou');
        $this->assertNull($contact->refresh()->portal_revoked_at);

        $page->callTableAction('portalDisable', $contact)->assertNotified('Acesso bloqueado')
            ->assertSee('Bloqueado')->assertTableActionHidden('portalDisable', $contact)
            ->assertTableActionHidden('portalInvite', $contact)->assertTableActionVisible('portalRestore', $contact);
        $this->assertNotNull($contact->refresh()->portal_revoked_at);
        $this->assertTrue($contact->active);
        $page->mountTableAction('editContact', $contact)->assertMountedActionModalSee('Alterar o e-mail mantém o bloqueio')
            ->fillForm(['email' => 'ana.final@example.test'])->callMountedAction()->assertHasNoActionErrors()
            ->assertSee('Bloqueado')->callTableAction('portalRestore', $contact)->assertHasNoTableActionErrors()
            ->assertSee('Somente certificados autorizados')->assertTableActionVisible('portalInvite', $contact);
        $this->assertNull($contact->refresh()->portal_revoked_at);
        $this->assertFalse((bool) $contact->portal_full_access);
    }

    public function test_location_drawer_accepts_free_types_and_preserves_hidden_legacy_values(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $this->roleFor($member, PermissionKey::CustomersManage);
        $customer = app(ManageCustomers::class)->save($member->user, null, [
            'person_type' => 'company', 'legal_name' => 'Cliente das instalações',
        ]);
        $page = Livewire::test(LocationsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->mountAction(TestAction::make('addLocation')->table())
            ->assertMountedActionModalSee(['Tipo de instalação', 'Nome da unidade ou instalação',
                'Endereço da instalação (opcional)', 'Rua, avenida ou outro logradouro', 'Cancelar'])
            ->assertMountedActionModalDontSee(['Contato no local', 'Número IMO da embarcação',
                'Código da instalação no cliente', 'Observações sobre o local', 'Cadastrar tipo de instalação']);
        $manager = $page->instance();
        $fields = $manager->getSchema($manager->getMountedActionSchemaName())->getFlatFields();
        $this->assertSame(['type_name', 'name'], array_slice(array_keys($fields), 0, 2));
        $this->assertContains('Embarcação', $fields['type_name']->getDatalistOptions());

        $page->fillForm(['type_name' => '', 'name' => 'Navio Esmeralda'])
            ->callMountedAction()->assertHasActionErrors(['type_name' => 'required'])
            ->assertSchemaStateSet(['name' => 'Navio Esmeralda'])
            ->fillForm(['type_name' => 'Embarcação', 'name' => ''])
            ->callMountedAction()->assertHasActionErrors(['name' => 'required'])
            ->assertSchemaStateSet(['type_name' => 'Embarcação']);
        $this->assertFalse($customer->locations()->exists());

        $page->fillForm(['name' => 'Navio Esmeralda'])
            ->callMountedAction()->assertHasNoActionErrors()->assertNotified('Instalação salva');
        $location = $customer->locations()->sole();
        $this->assertNull($location->address);
        $this->assertSame('LOC-001', $location->code);
        $this->assertSame('vessel', $location->type->value);
        $location->update(['external_code' => 'UBU-001', 'notes' => 'Portaria 2', 'imo_number' => '1234567']);
        $page->mountAction(TestAction::make('editLocation')->table($location))
            ->assertSchemaStateSet(['name' => 'Navio Esmeralda', 'type_name' => 'Embarcação']);
        $address = $page->instance()->mountedActionSchema0->getComponentByStatePath('address');
        $this->assertFalse($address->isCollapsed());
        $this->assertFalse($address->isCollapsible());
        $page->fillForm(['name' => 'Esmeralda II', 'type_name' => 'Navio de apoio'])
            ->callMountedAction()->assertHasNoActionErrors();
        $location->refresh();
        $this->assertSame('Navio de apoio', $location->type_name);
        $this->assertSame('UBU-001', $location->external_code);
        $this->assertSame('Portaria 2', $location->notes);
        $this->assertSame('1234567', $location->imo_number);
    }

    public function test_location_type_suggestions_are_scoped_to_the_company(): void
    {
        $manage = app(ManageCustomers::class);
        foreach (['Depósito de outra empresa', 'Terminal próprio'] as $type) {
            $member = TenantMembership::factory()->create();
            $this->signIn($member);
            $this->roleFor($member, PermissionKey::CustomersManage);
            $manage->save($member->user, null, [
                'person_type' => 'company', 'legal_name' => 'Cliente com instalação',
                'new_locations' => [['name' => 'Unidade A', 'type_name' => $type]],
            ]);
        }
        $customer = $manage->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Segundo cliente']);
        $manager = Livewire::test(LocationsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->mountAction(TestAction::make('addLocation')->table())->instance();
        $options = $manager->getSchema($manager->getMountedActionSchemaName())->getFlatFields()['type_name']->getDatalistOptions();
        $this->assertContains('Terminal próprio', $options);
        $this->assertNotContains('Depósito de outra empresa', $options);
    }

    public function test_form_displays_invalid_document_and_location_errors(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $this->roleFor($member, PermissionKey::CustomersManage);
        Livewire::test(CreateCustomer::class)->fillForm([
            'legal_name' => 'Teste', 'person_type' => 'individual', 'tax_id' => '123',
        ])->call('create')->assertHasFormErrors(['tax_id']);

        $page = Livewire::test(CreateCustomer::class)->fillForm([
            'legal_name' => 'Teste', 'person_type' => 'company',
            'new_locations' => [
                ['name' => 'Unidade 1', 'type_name' => 'Filial'],
                ['name' => '', 'type_name' => 'Filial'],
            ],
        ]);
        $key = array_keys($page->get('data.new_locations'))[1];
        $page->call('create')->assertHasErrors(['data.new_locations.'.$key.'.name']);
        $this->assertSame(0, Customer::query()->count());
    }

    public function test_document_input_requires_digits_and_correct_length_by_person_type(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $this->roleFor($member, PermissionKey::CustomersManage);

        foreach ([
            ['individual', '5299822472'],
            ['individual', '529982247250'],
            ['individual', '52998224724'],
            ['individual', '5299822472A'],
            ['company', '1234567800019'],
            ['company', '123456780001950'],
            ['company', '12345678000199'],
            ['company', '12ABC34501DE35'],
        ] as [$type, $document]) {
            Livewire::test(CreateCustomer::class)->fillForm([
                'legal_name' => 'Cliente teste', 'person_type' => $type, 'tax_id' => $document,
            ])->call('create')->assertHasFormErrors(['tax_id']);
        }

        Livewire::test(CreateCustomer::class)->fillForm([
            'legal_name' => 'Cliente PF', 'person_type' => 'individual', 'tax_id' => '52998224725',
        ])->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('customers', ['tax_id' => '52998224725']);

        $legacy = app(ManageCustomers::class)->save($member->user, null, [
            'legal_name' => 'Cliente legado', 'person_type' => 'company', 'tax_id' => '12ABC34501DE35',
        ]);
        Livewire::test(EditCustomer::class, ['record' => $legacy->id])
            ->fillForm(['legal_name' => 'Cliente legado atualizado'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('12ABC34501DE35', $legacy->fresh()->tax_id);
    }

    public function test_mounted_list_rechecks_revoked_permission(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $role = $this->roleFor($member, PermissionKey::CustomersManage);
        app(ManageCustomers::class)->save($member->user, null, [
            'person_type' => 'individual', 'legal_name' => 'Cliente protegido',
        ]);
        $page = Livewire::test(ListCustomers::class);
        $role->active = false;
        $role->save();
        $page->set('tableSearch', 'Cliente')->assertForbidden();
    }

    public function test_real_routes_hide_unauthorized_records_and_menu(): void
    {
        $first = TenantMembership::factory()->create();
        $this->signIn($first);
        $this->roleFor($first, PermissionKey::CustomersManage);
        $customer = app(ManageCustomers::class)->save($first->user, null, [
            'person_type' => 'individual', 'legal_name' => 'Cliente isolado',
        ]);
        $second = TenantMembership::factory()->create();
        $this->signIn($second);
        $this->roleFor($second, PermissionKey::CustomersManage);
        $this->get('/app/'.$second->tenant->slug.'/customers/'.$customer->id)->assertNotFound();
        $this->get('/app/'.$second->tenant->slug.'/customers/'.$customer->id.'/edit')->assertNotFound();
        $this->get('/app/'.$first->tenant->slug.'/customers')->assertForbidden();
        $unauthorized = TenantMembership::factory()->for($second->tenant)->create();
        $this->signIn($unauthorized);
        $this->get('/app/'.$second->tenant->slug.'/customers')->assertForbidden();
        $this->get('/app/'.$second->tenant->slug.'/customers/create')->assertForbidden();
    }
}
