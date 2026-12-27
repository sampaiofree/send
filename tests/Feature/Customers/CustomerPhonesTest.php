<?php

namespace Tests\Feature\Customers;

use App\Actions\Customers\ManageCustomers;
use App\Enums\PermissionKey;
use App\Filament\Resources\CustomerResource\Pages\CreateCustomer;
use App\Filament\Resources\CustomerResource\Pages\EditCustomer;
use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Filament\Resources\CustomerResource\Pages\ViewCustomer;
use App\Filament\Resources\CustomerResource\RelationManagers\ContactsRelationManager;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\TenantMembership;
use App\Services\Customers\PhoneNumbers;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;

class CustomerPhonesTest extends AuthorizationTestCase
{
    private function signIn(): TenantMembership
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->actingAs($member->user);
        $this->roleFor($member, PermissionKey::CustomersManage);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);

        return $member;
    }

    private function phones(): array
    {
        return [
            ['country' => 'BR', 'number' => '11912345678'],
            ['country' => 'US', 'number' => '2025550123'],
        ];
    }

    public function test_multiple_phones_are_stored_and_edited_in_both_real_forms(): void
    {
        $member = $this->signIn();
        Livewire::test(CreateCustomer::class)->fillForm([
            'legal_name' => 'Cliente fictício', 'person_type' => 'company',
            'phones' => $this->phones(),
            'new_contacts' => [['name' => 'Contato integrado', 'phones' => $this->phones()]],
        ])->call('create')->assertHasNoFormErrors();
        $customer = Customer::query()->sole();
        $expected = [
            ['country' => 'BR', 'number' => '5511912345678'],
            ['country' => 'US', 'number' => '12025550123'],
        ];
        $this->assertEquals($expected, $customer->phones);
        $this->assertEquals($expected, $customer->contacts()->sole()->phones);
        Livewire::test(EditCustomer::class, ['record' => $customer->id])
            ->call('save')->assertHasNoFormErrors();
        $this->assertEquals($expected, $customer->fresh()->phones);
        Livewire::test(ContactsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->callAction(TestAction::make('addContact')->table(), data: ['name' => 'Outro contato', 'phones' => $this->phones()])
            ->assertHasNoActionErrors();
        $contact = $customer->contacts()->where('name', 'Outro contato')->sole();
        $this->assertEquals($expected, $contact->phones);
        $edit = Livewire::test(ContactsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class]);
        $edit->callAction(TestAction::make('editContact')->table($contact), data: ['name' => 'Outro contato', 'phones' => [['country' => 'BR', 'number' => '2133334444']]])->assertHasNoActionErrors();
        $this->assertEquals([['country' => 'BR', 'number' => '552133334444']], $contact->fresh()->phones);
        Livewire::test(ListCustomers::class)->searchTable('+55 (11) 91234-5678')->assertCanSeeTableRecords([$customer]);
        Livewire::test(ListCustomers::class)->searchTable('2133334444')->assertCanSeeTableRecords([$customer]);
        $this->assertStringNotContainsString('5511912345678', ActivityLog::query()->where('customer_id', $customer->id)->get()->toJson());
        $this->assertSame('BR', array_key_first(PhoneNumbers::countryOptions()));
        $this->assertStringContainsString('+55', PhoneNumbers::countryOptions()['BR']);
    }

    public function test_invalid_country_area_code_length_and_letters_are_rejected(): void
    {
        $member = $this->signIn();
        $manage = app(ManageCustomers::class);
        $base = ['legal_name' => 'Demo', 'person_type' => 'company'];
        foreach ([
            ['country' => 'BR', 'number' => '00123456789'],
            ['country' => 'BR', 'number' => '11912345'],
            ['country' => 'BR', 'number' => '11912A45678'],
            ['country' => 'BR', 'number' => ''],
            ['country' => 'XX', 'number' => '11912345678'],
            ['country' => 'BR', 'number' => '5511912345678'],
        ] as $phone) {
            try {
                $manage->save($member->user, null, $base + ['phones' => [$phone]]);
                $this->fail('Invalid phone accepted');
            } catch (ValidationException $failure) {
                $this->assertTrue(collect(array_keys($failure->errors()))->contains(fn ($key) => str_starts_with($key, 'phones.0.')));
            }
        }
        $this->assertSame(0, Customer::query()->count());
        $customer = $manage->save($member->user, null, $base);
        try {
            $manage->saveContact($member->user, $customer, null, ['name' => 'Inválido', 'phones' => [['country' => 'BR', 'number' => '00123456789']]]);
            $this->fail('Invalid contact phone accepted');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('phones.0.number', $failure->errors());
        }
        $this->assertDatabaseMissing('customer_contacts', ['tenant_id' => $member->tenant_id]);
    }

    public function test_legacy_data_is_preserved_and_valid_numbers_can_be_replaced(): void
    {
        $member = $this->signIn();
        $manage = app(ManageCustomers::class);
        $customer = $manage->save($member->user, null, ['legal_name' => 'Legado', 'person_type' => 'company']);
        DB::table('customers')->where('id', $customer->id)->update(['phone' => '(00) 0000-0000']);
        $customer = $customer->fresh();
        $this->assertNull(PhoneNumbers::fromLegacy($customer->phone));
        $this->assertStringContainsString('corrigir', PhoneNumbers::display($customer->phones, $customer->phone)[0]);
        $this->assertSame([['country' => 'BR', 'number' => '552133334444']], PhoneNumbers::fromLegacy('(21) 3333-4444'));
        Livewire::test(EditCustomer::class, ['record' => $customer->id])->fillForm(['legal_name' => 'Legado atualizado'])->call('save')->assertHasNoFormErrors();
        $this->assertNull($customer->fresh()->phones);
        Livewire::test(EditCustomer::class, ['record' => $customer->id])->fillForm(['phones' => $this->phones()])->call('save')->assertHasNoFormErrors();
        $this->assertSame('(00) 0000-0000', $customer->fresh()->phone);
        $this->assertCount(2, $customer->fresh()->phones);
        Livewire::test(EditCustomer::class, ['record' => $customer->id])->fillForm(['phones' => []])->call('save')->assertHasNoFormErrors();
        $this->assertSame([], $customer->fresh()->phones);
    }
}
