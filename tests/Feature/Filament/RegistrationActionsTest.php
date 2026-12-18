<?php

namespace Tests\Feature\Filament;

use App\Actions\AssetTypes\SaveAssetType;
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
    public function test_five_actions_work_without_work_order_access_or_resource_page_conventions(): void
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::AssetsManage, PermissionKey::ServicesManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $this->assertFalse($member->user->can('create', WorkOrder::class));
        $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Balança demo', 'active' => true, 'fields' => []]);
        $category = Service::factory()->create()->service_category_id;

        $page = Livewire::test(RegistrationForm::class)
            ->assertDontSee('Cadastrar novo contato')->assertDontSee('Cadastrar novo equipamento')
            ->callAction(TestAction::make('registerCustomer')->schemaComponent('company'), ['legal_name' => 'Cliente demo'])
            ->assertHasNoActionErrors();
        $company = Customer::sole();
        $contact = TestAction::make('registerContact')->schemaComponent('people');
        $page->assertSet('fields.company', $company->id)
            ->callAction($contact, ['name' => 'Ana Demo'])->assertHasNoActionErrors()
            ->callAction($contact, ['name' => 'Bia Demo'])->assertHasNoActionErrors()
            ->callAction(TestAction::make('registerLocation')->schemaComponent('site'), ['name' => 'Sede demo'])->assertHasNoActionErrors()
            ->callAction(TestAction::make('registerAsset')->schemaComponent('instrument'), ['asset_type_id' => $type->id, 'tag' => 'B-1'])->assertHasNoActionErrors()
            ->callAction(TestAction::make('registerService')->schemaComponent('procedure'), ['service_category_id' => $category, 'name' => 'Ensaio demo'])->assertHasNoActionErrors();

        $page->assertSet('fields.people', $company->contacts()->orderBy('id')->pluck('id')->all())
            ->assertSet('fields.site', $company->locations()->sole()->id)
            ->assertSet('fields.instrument', $company->assets()->sole()->id)
            ->assertSet('fields.procedure', Service::where('name', 'Ensaio demo')->sole()->id);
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
