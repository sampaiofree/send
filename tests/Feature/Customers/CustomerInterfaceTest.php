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

    public function test_real_filament_create_edit_list_and_nested_actions(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $this->roleFor($member, PermissionKey::CustomersManage);

        Livewire::test(CreateCustomer::class)
            ->fillForm([
                'internal_code' => 'UX-001',
                'person_type' => 'company',
                'legal_name' => 'Cliente Demo UX',
                'tax_id' => '12.345.678/0001-95',
                'primary_address' => ['city' => 'Niterói', 'state' => 'RJ'],
                'new_contacts' => [['name' => 'Contato integrado']],
                'new_locations' => [['code' => 'INT-1', 'name' => 'Local integrado', 'type' => 'vessel']],
            ])->call('create')->assertHasNoFormErrors();

        $customer = Customer::query()->sole();
        $this->assertSame('Niterói', $customer->primaryLocation->address['city']);
        $this->assertDatabaseHas('customer_contacts', ['customer_id' => $customer->id, 'name' => 'Contato integrado']);
        $this->assertDatabaseHas('customer_locations', ['customer_id' => $customer->id, 'code' => 'INT-1']);

        Livewire::test(EditCustomer::class, ['record' => $customer->id])
            ->fillForm(['legal_name' => 'Cliente UX atualizado', 'primary_address' => ['city' => 'São Paulo']])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('São Paulo', $customer->fresh()->primaryLocation->address['city']);

        Livewire::test(ContactsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->callAction(TestAction::make('addContact')->table(), data: ['name' => 'Contato de teste', 'email' => 'demo@example.test'])
            ->assertHasNoActionErrors();
        Livewire::test(LocationsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->callAction(TestAction::make('addLocation')->table(), data: ['name' => 'Unidade de teste', 'code' => 'UN-1', 'type' => 'site'])
            ->assertHasNoActionErrors();

        Livewire::test(LocationsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->callAction(TestAction::make('addLocation')->table(), data: ['name' => 'Duplicada', 'code' => 'UN-1', 'type' => 'site'])
            ->assertHasActionErrors(['code']);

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

    public function test_form_displays_invalid_document_and_duplicated_location_errors(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $this->roleFor($member, PermissionKey::CustomersManage);
        Livewire::test(CreateCustomer::class)->fillForm([
            'internal_code' => 'BAD', 'legal_name' => 'Teste', 'person_type' => 'individual', 'tax_id' => '123',
        ])->call('create')->assertHasFormErrors(['tax_id']);

        $page = Livewire::test(CreateCustomer::class)->fillForm([
            'internal_code' => 'BAD', 'legal_name' => 'Teste', 'person_type' => 'company',
            'new_locations' => [
                ['code' => 'DUP', 'name' => 'Unidade 1', 'type' => 'site'],
                ['code' => 'DUP', 'name' => 'Unidade 2', 'type' => 'site'],
            ],
        ]);
        $key = array_keys($page->get('data.new_locations'))[1];
        $page->call('create')->assertHasErrors(['data.new_locations.'.$key.'.code']);
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_mounted_list_rechecks_revoked_permission(): void
    {
        $member = TenantMembership::factory()->create();
        $this->signIn($member);
        $role = $this->roleFor($member, PermissionKey::CustomersManage);
        app(ManageCustomers::class)->save($member->user, null, [
            'internal_code' => 'A', 'person_type' => 'individual', 'legal_name' => 'Cliente protegido',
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
            'internal_code' => 'A', 'person_type' => 'individual', 'legal_name' => 'Cliente isolado',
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
