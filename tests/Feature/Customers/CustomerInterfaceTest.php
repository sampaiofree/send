<?php

namespace Tests\Feature\Customers;

use App\Actions\Customers\ManageCustomers;
use App\Enums\PermissionKey;
use App\Filament\Resources\CustomerResource\Pages\CreateCustomer;
use App\Filament\Resources\CustomerResource\Pages\EditCustomer;
use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Filament\Resources\CustomerResource\Pages\ViewCustomer;
use App\Filament\Resources\CustomerResource\RelationManagers\ContactsRelationManager;
use App\Filament\Resources\CustomerResource\RelationManagers\LocationsRelationManager;
use App\Models\Customer;
use App\Models\CustomerLocationType;
use App\Models\TenantMembership;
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
        $page->set('mountedActions.0.data.new_contacts.demo.name', 'Pessoa fictícia')
            ->callMountedAction()->assertHasNoActionErrors()->assertSet('mountedActions', [])
            ->assertSet('tableSearch', 'Atlântico')->assertSet('tableFilters.person_type.value', 'company');
        $record = Customer::sole();
        $page->assertCanSeeTableRecords([$record])->mountAction(TestAction::make('edit')->table($record))
            ->assertSet('mountedActions.0.data.primary_address.city', 'Niterói')
            ->set('mountedActions.0.data.notes', '0')->callMountedAction()->assertHasNoActionErrors()
            ->assertSet('mountedActions', [])->assertSet('tableSearch', 'Atlântico');
        $this->assertSame('0', $record->fresh()->notes);
        $this->assertSame('Pessoa fictícia', $record->contacts()->sole()->name);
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
                'new_locations' => [['name' => 'Local integrado', 'customer_location_type_id' => CustomerLocationType::query()->where('code', 'vessel')->sole()->id]],
            ])->call('create')->assertHasNoFormErrors();

        $customer = Customer::query()->sole();
        $this->assertSame('Niterói', $customer->primaryLocation->address['city']);
        $this->assertSame('CLI-001', $customer->internal_code);
        $this->assertDatabaseHas('customer_contacts', ['customer_id' => $customer->id, 'name' => 'Contato integrado']);
        $this->assertDatabaseHas('customer_locations', ['customer_id' => $customer->id, 'code' => 'LOC-002']);

        Livewire::test(EditCustomer::class, ['record' => $customer->id])
            ->fillForm(['legal_name' => 'Cliente UX atualizado', 'primary_address' => ['city' => 'São Paulo']])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('São Paulo', $customer->fresh()->primaryLocation->address['city']);

        Livewire::test(ContactsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->callAction(TestAction::make('addContact')->table(), data: ['name' => 'Contato de teste', 'email' => 'demo@example.test'])
            ->assertHasNoActionErrors();
        Livewire::test(LocationsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->assertSee('Local integrado')->assertDontSee('LOC-002')->assertDontSee('Código da localização')
            ->callAction(TestAction::make('addLocation')->table(), data: ['name' => 'Unidade de teste', 'customer_location_type_id' => CustomerLocationType::query()->where('code', 'site')->sole()->id])
            ->assertHasNoActionErrors();

        Livewire::test(LocationsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->callAction(TestAction::make('addLocation')->table(), data: ['name' => 'Duplicada', 'customer_location_type_id' => CustomerLocationType::query()->where('code', 'site')->sole()->id])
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

    public function test_location_drawer_separates_the_name_from_the_contact_and_preserves_optional_data(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $this->roleFor($member, PermissionKey::CustomersManage);
        $customer = app(ManageCustomers::class)->save($member->user, null, [
            'person_type' => 'company', 'legal_name' => 'Cliente das instalações',
        ]);
        $vessel = CustomerLocationType::query()->where('code', 'vessel')->sole();
        $page = Livewire::test(LocationsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->mountAction(TestAction::make('addLocation')->table())
            ->assertMountedActionModalSee(['Tipo de instalação', 'Nome da unidade ou instalação',
                'Ex.: Matriz, Filial Vitória, Unidade Industrial ou nome da embarcação.', 'Endereço da instalação (opcional)',
                'Rua, avenida ou outro logradouro', 'Contato no local (opcional)', 'Nome do responsável no local',
                'Informações complementares', 'Código da instalação no cliente (opcional)',
                'Informe apenas se o cliente possuir uma identificação interna para esta unidade.',
                'Observações sobre o local', 'Cancelar'])
            ->assertMountedActionModalDontSee('Número IMO da embarcação');
        $manager = $page->instance();
        $fields = $manager->getSchema($manager->getMountedActionSchemaName())->getFlatFields();
        $this->assertSame(['customer_location_type_id', 'name'], array_slice(array_keys($fields), 0, 2));
        $this->assertSame(['external_code', 'notes'], array_slice(array_keys($fields), -2));
        $this->assertFalse($fields['external_code']->isRequired());
        $section = $fields['external_code']->getContainer()->getParentComponent();
        $this->assertSame('Informações complementares', $section->getHeading());
        $this->assertTrue($section->isCollapsible());
        $this->assertTrue($section->isCollapsed());

        $page->fillForm(['customer_location_type_id' => $vessel->id])
            ->assertMountedActionModalSee(['Nome da embarcação', 'Ex.: Navio Esmeralda.', 'Dados da embarcação', 'Tipo de embarcação', 'Número IMO da embarcação'])
            ->assertMountedActionModalDontSee(['Nome da unidade ou instalação', 'Filial Vitória'])
            ->fillForm(['external_code' => 'UBU-001', 'email' => 'inválido'])
            ->callMountedAction()->assertHasActionErrors(['name' => 'required', 'email' => 'email'])
            ->assertSchemaStateSet(['external_code' => 'UBU-001']);
        $this->assertFalse($customer->locations()->exists());

        $page->fillForm(['name' => 'Navio Esmeralda', 'email' => null, 'imo_number' => '1234567', 'notes' => 'Portaria 2'])
            ->callMountedAction()->assertHasNoActionErrors()->assertNotified('Instalação salva');
        $location = $customer->locations()->sole();
        $this->assertNull($location->address);
        $this->assertSame('LOC-001', $location->code);
        $page->mountAction(TestAction::make('editLocation')->table($location))
            ->assertMountedActionModalSee('Nome da embarcação')->assertMountedActionModalSee('Salvar instalação')
            ->assertSchemaStateSet(['external_code' => 'UBU-001', 'notes' => 'Portaria 2']);
        $manager = $page->instance();
        $fields = $manager->getSchema($manager->getMountedActionSchemaName())->getFlatFields();
        $this->assertFalse($fields['external_code']->getContainer()->getParentComponent()->isCollapsed());
        $page->fillForm(['responsible_name' => 'Ana Fictícia'])->callMountedAction()->assertHasNoActionErrors();
        $location->refresh();
        $this->assertSame('UBU-001', $location->external_code);
        $this->assertSame('Portaria 2', $location->notes);
        $this->assertSame('1234567', $location->imo_number);
        $this->assertSame('Ana Fictícia', $location->responsible_name);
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
                ['name' => 'Unidade 1', 'customer_location_type_id' => CustomerLocationType::query()->where('code', 'site')->sole()->id],
                ['name' => '', 'customer_location_type_id' => CustomerLocationType::query()->where('code', 'site')->sole()->id],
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
