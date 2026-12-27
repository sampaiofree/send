<?php

namespace Tests\Feature\Customers;

use App\Actions\CustomerRequests\RequestRegistration;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Registrations\RegisterFormOption;
use App\Enums\PermissionKey;
use App\Models\Customer;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Authorization\AuthorizationTestCase;

class CustomerMasksTest extends AuthorizationTestCase
{
    private User $actor;

    private ManageCustomers $customers;

    protected function setUp(): void
    {
        parent::setUp();
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomersManage, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage);
        $this->actor = $member->user;
        $this->customers = app(ManageCustomers::class);
    }

    public function test_customer_contact_and_location_accept_brazilian_masks_without_losing_leading_zeroes(): void
    {
        $customer = $this->customers->save($this->actor, null, [
            'legal_name' => 'Cliente', 'person_type' => 'individual', 'tax_id' => '529.982.247-25',
            'email' => 'cliente+compras@example.test',
            'phones' => [['country' => 'BR', 'number' => '+55 (11) 91234-5678'], ['country' => 'US', 'number' => '2025550123']],
            'primary_address' => ['postal_code' => '01001-000'],
            'new_contacts' => [['name' => 'Contato', 'phones' => [['country' => 'BR', 'number' => '(21) 3333-4444']]]],
            'new_locations' => [[
                'name' => 'Unidade', 'type' => 'facility', 'address' => ['country' => 'Brasil', 'postal_code' => '01234-567'],
                'responsible_name' => 'Responsável', 'phone' => '+55 (11) 3333-4444', 'email' => 'unidade@example.test',
            ]],
        ])->fresh();

        $this->assertSame('52998224725', $customer->tax_id);
        $this->assertSame('cliente+compras@example.test', $customer->email);
        $this->assertSame(['5511912345678', '12025550123'], array_column($customer->phones, 'number'));
        $this->assertSame('01001000', $customer->primaryLocation->address['postal_code']);
        $this->assertSame('552133334444', $customer->contacts()->sole()->phones[0]['number']);
        $location = $customer->locations()->where('name', 'Unidade')->sole();
        $this->assertSame('01234567', $location->address['postal_code']);
        $this->assertSame('1133334444', $location->phone);
    }

    public function test_quick_registration_uses_the_same_rules_and_keeps_international_contacts(): void
    {
        $quick = app(RegisterFormOption::class);
        $context = new RequestRegistration(null);
        $customer = $quick->customer($this->actor, $context, [
            'legal_name' => 'Empresa', 'person_type' => 'company', 'tax_id' => '12.345.678/0001-95',
            'phones' => [['country' => 'BR', 'number' => '(11) 91234-5678']],
        ]);
        $this->assertSame('12345678000195', $customer->tax_id);
        $this->assertSame('5511912345678', $customer->phones[0]['number']);
        $contact = $quick->contact($this->actor, $context, $customer->id, [
            'name' => 'Contato', 'phones' => [['country' => 'US', 'number' => '2025550123']],
        ]);
        $this->assertSame('12025550123', $contact->phones[0]['number']);
        $location = $quick->location($this->actor, $context, $customer->id, [
            'name' => 'Filial', 'type' => 'site', 'phone' => '020 7946 0000',
            'address' => ['country' => 'Reino Unido', 'postal_code' => 'SW1A 1AA'],
        ]);
        $this->assertSame('SW1A 1AA', $location->address['postal_code']);
        $this->assertSame('020 7946 0000', $location->phone);
        $local = $quick->location($this->actor, $context, $customer->id, [
            'name' => 'Matriz', 'type' => 'site', 'phone' => '+44 20 7946 0000',
        ]);
        $this->assertSame('+44 20 7946 0000', $local->phone);
    }

    public function test_invalid_fields_report_the_exact_repeater_path_and_roll_back(): void
    {
        $fields = [
            'email' => 'cliente@local',
            'phones.1.number' => '+55 (11) 91234-5678',
            'primary_address.postal_code' => '0100-1000',
            'new_contacts.0.email' => 'contato@local',
            'new_contacts.0.phones.0.number' => '(00) 91234-5678',
            'new_locations.0.phone' => '(11) 91234-567',
            'new_locations.0.email' => 'unidade@local',
            'new_locations.0.address.postal_code' => '01001-00X',
        ];
        foreach ($fields as $path => $invalid) {
            $data = [
                'legal_name' => 'Cliente', 'person_type' => 'company',
                'phones' => [['country' => 'BR', 'number' => '11912345678'], ['country' => 'BR', 'number' => '2133334444']],
                'new_contacts' => [['name' => 'Contato', 'phones' => [['country' => 'BR', 'number' => '11912345678']]]],
                'new_locations' => [['name' => 'Filial', 'type' => 'site']],
            ];
            data_set($data, $path, $invalid);
            try {
                $this->customers->save($this->actor, null, $data);
                $this->fail("Invalid value accepted for {$path}.");
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey($path, $failure->errors());
            }
        }
        $this->assertSame(0, Customer::count());
    }

    public function test_editing_other_fields_preserves_legacy_values_until_explicitly_changed(): void
    {
        $profile = ['legal_name' => 'Cliente', 'person_type' => 'company', 'tax_id' => '12.ABC.345/01DE-35'];
        $customer = $this->customers->save($this->actor, null, $profile + ['primary_address' => ['city' => 'São Paulo']]);
        $location = $this->customers->saveLocation($this->actor, $customer, null, ['name' => 'Filial', 'type' => 'site']);
        DB::table('customers')->where('id', $customer->id)->update(['email' => 'contato@local']);
        DB::table('customer_locations')->where('id', $customer->primary_location_id)->update(['address' => json_encode(['postal_code' => '01001-000'])]);
        DB::table('customer_locations')->where('id', $location->id)->update(['phone' => 'Ramal 123', 'address' => json_encode(['postal_code' => 'antigo'])]);

        $customer = $this->customers->save($this->actor, $customer, $profile + [
            'email' => 'contato@local', 'notes' => 'Atualização', 'primary_address' => ['postal_code' => '01001000'],
        ]);
        $this->assertSame('contato@local', $customer->email);
        $this->assertSame('12ABC34501DE35', $customer->tax_id);
        $this->assertSame('01001-000', $customer->primaryLocation->address['postal_code']);
        $location = $this->customers->saveLocation($this->actor, $customer, $location, [
            'name' => 'Unidade', 'type' => 'site', 'phone' => 'Ramal 123', 'address' => ['postal_code' => 'antigo'],
        ]);
        $this->assertSame('Ramal 123', $location->phone);
        $this->assertSame('antigo', $location->address['postal_code']);

        $this->expectException(ValidationException::class);
        $this->customers->saveLocation($this->actor, $customer, $location, ['name' => 'Unidade', 'type' => 'site', 'phone' => 'Ramal 124']);
    }
}
