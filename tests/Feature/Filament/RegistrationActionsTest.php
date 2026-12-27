<?php

namespace Tests\Feature\Filament;

use App\Enums\PermissionKey;
use App\Models\Customer;
use App\Models\Service;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Feature\Filament\Fixtures\RegistrationForm;

class RegistrationActionsTest extends AuthorizationTestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_generic_form_registers_related_options_but_cannot_create_equipment(): void
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::AssetsManage, PermissionKey::ServicesManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $this->assertFalse($member->user->can('create', WorkOrder::class));
        $category = Service::factory()->create()->service_category_id;

        $page = Livewire::test(RegistrationForm::class)
            ->assertDontSee('Cadastrar novo contato')->assertDontSee('Cadastrar novo equipamento')
            ->callAction(TestAction::make('registerCustomer')->schemaComponent('company'), [
                'legal_name' => '  Cliente demo', 'tax_id' => '12.345.678/0001-95',
                'phones' => [['country' => 'BR', 'number' => '(11) 91234-5678']],
            ])
            ->assertHasNoActionErrors();
        $company = Customer::sole();
        $this->assertSame('Cliente demo', $company->legal_name);
        $this->assertSame('12345678000195', $company->tax_id);
        $this->assertSame('5511912345678', $company->phones[0]['number']);
        $contact = TestAction::make('registerContact')->schemaComponent('people');
        $page->assertSet('fields.company', $company->id)
            ->callAction($contact, ['name' => "\u{00A0}  Ana  Demo", 'phones' => [['country' => 'BR', 'number' => '(21) 3333-4444']]])->assertHasNoActionErrors()
            ->callAction($contact, ['name' => 'Bia Demo'])->assertHasNoActionErrors()
            ->callAction(TestAction::make('registerLocation')->schemaComponent('site'), ['type_name' => 'Matriz', 'name' => '  Sede demo'])->assertHasNoActionErrors()
            ->assertDontSee('Cadastrar novo equipamento')
            ->callAction(TestAction::make('registerService')->schemaComponent('procedure'), ['service_category_id' => $category, 'name' => 'Ensaio demo'])->assertHasNoActionErrors();

        $this->assertSame(['Ana  Demo', 'Bia Demo'], $company->contacts()->orderBy('id')->pluck('name')->all());
        $this->assertSame('552133334444', $company->contacts()->oldest('id')->first()->phones[0]['number']);
        $this->assertSame('Sede demo', $company->locations()->sole()->name);
        $page->assertSet('fields.people', $company->contacts()->orderBy('id')->pluck('id')->all())
            ->assertSet('fields.site', $company->locations()->sole()->id)
            ->assertSet('fields.instrument', null)
            ->assertSet('fields.procedure', Service::where('name', 'Ensaio demo')->sole()->id);
        $this->assertSame(0, $company->assets()->count());
        $this->assertSame(0, WorkOrder::count());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_destination_permission_cannot_bypass_host_authorization(): void
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::ServicesManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $category = Service::factory()->create()->service_category_id;
        $this->assertTrue($member->user->can('create', Service::class));

        Livewire::test(RegistrationForm::class)
            ->callAction(TestAction::make('registerService')->schemaComponent('procedure'), ['service_category_id' => $category, 'name' => 'Não permitido'])
            ->assertForbidden();

        $this->assertSame(1, Service::count());
    }
}
