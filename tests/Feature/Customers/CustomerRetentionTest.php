<?php

namespace Tests\Feature\Customers;

use App\Actions\Authorization\SwitchActingMode;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\Platform\DefineTenantOwner;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Enums\PermissionKey as Key;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\CustomerResource\Pages\CustomerRetention;
use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Models\Customer;
use App\Models\Service;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\WorkOrderFixture;

class CustomerRetentionTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = TenantMembership::factory()->create();
        $this->activate($this->member);
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
    }

    public function test_only_authorized_staff_can_see_the_panel_and_filter_customers(): void
    {
        $this->roleFor($this->member, Key::CustomersManage);
        $this->customer('Sem contratação');
        $url = CustomerResource::getUrl();
        $panel = CustomerResource::getUrl('retention');
        $foreign = TenantMembership::factory()->create();
        $this->get($url.'?filters[segment][value]=served')->assertOk()
            ->assertDontSee('Retenção de clientes')->assertSee('Sem contratação')->assertDontSee('Último serviço em');
        $this->get($panel)->assertForbidden();

        $this->activate($this->member);
        $role = $this->roleFor($this->member, Key::CustomersViewRetention);
        $this->get($url)->assertOk()->assertSeeInOrder(['Lista de clientes', 'Retenção de clientes']);
        $this->get($panel)->assertOk()->assertDontSee('Ver demonstração');
        $this->get('/app/'.$foreign->tenant->slug.'/customers/retention')->assertForbidden();
        $this->activate($this->member);
        Filament::setTenant($this->member->tenant);
        Livewire::test(CustomerRetention::class)->assertActionHidden('toggleDemonstration')
            ->call('toggleDemonstration')->assertForbidden();
        $page = Livewire::test(CustomerRetention::class);
        $role->update(['active' => false]);
        $page->call('$refresh')->assertForbidden();
    }

    public function test_retention_permission_alone_cannot_open_the_customer_register_or_panel(): void
    {
        $this->roleFor($this->member, Key::CustomersViewRetention);
        $base = '/app/'.$this->member->tenant->slug.'/customers';
        $this->get($base)->assertForbidden();
        $this->get($base.'/retention')->assertForbidden();
    }

    public function test_demonstration_is_read_only_and_only_available_with_full_access(): void
    {
        app(TenantContext::class)->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $this->member->tenant, $this->member->id, 'Apresentação', 'password');
        $this->activate($this->member->refresh());
        $page = Livewire::test(CustomerRetention::class)->assertSee('Ver demonstração');
        DB::enableQueryLog();
        try {
            $page->callAction('toggleDemonstration')->assertSet('demonstrating', true)
                ->assertSee('Dados fictícios')->assertSee('Sair da demonstração')->assertSee('480')
                ->assertDontSee('filters%5Bsegment%5D');
            $page->callAction('toggleDemonstration')->assertSet('demonstrating', false)
                ->assertDontSee('Dados fictícios')->assertSee('Ver demonstração');
            $this->assertEmpty(collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => preg_match('/^\s*(insert|replace|update|delete)\b/i', $sql))->all());
        } finally {
            DB::disableQueryLog();
        }

        $profile = $this->roleWith([Key::CustomersManage, Key::CustomersViewRetention]);
        app(SwitchActingMode::class)->execute($this->member->user, $profile->id, app(TenantContext::class)->modeStamp());
        Livewire::test(CustomerRetention::class)->assertActionHidden('toggleDemonstration')
            ->call('toggleDemonstration')->assertForbidden();
    }

    public function test_links_open_the_matching_list_with_oldest_service_first_and_preserve_the_filter(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 27)->setTime(12, 0));
        $this->roleFor($this->member, Key::CustomersManage, Key::CustomersViewRetention, Key::WorkOrdersManage, Key::WorkOrdersRelease, Key::ExecutionsRecord);
        $old = $this->customer('Zeta', '2025-01-10');
        $new = $this->customer('Alfa', '2025-11-01');
        $never = $this->customer('Sem contrato');
        $filters = ['segment' => ['value' => 'inactive_12_24']];
        $filtered = CustomerResource::getUrl('index', compact('filters'));
        $this->get(CustomerResource::getUrl('retention'))->assertOk()->assertSee($filtered);
        $this->get($filtered)->assertOk()->assertSeeInOrder(['Zeta', 'Último serviço em 10/01/2025', 'Alfa', 'Último serviço em 01/11/2025'])
            ->assertDontSee('Sem contrato');
        $this->activate($this->member);
        Filament::setTenant($this->member->tenant);
        $page = Livewire::test(ListCustomers::class)->filterTable('segment', 'inactive_12_24')
            ->assertCanSeeTableRecords([$old, $new], inOrder: true)->assertCanNotSeeTableRecords([$never]);
        $this->assertSame($filtered, CustomerResource::listUrl());
        $page->sortTable('legal_name', 'asc')->assertCanSeeTableRecords([$new, $old], inOrder: true)
            ->filterTable('segment', 'never_hired')->assertCanSeeTableRecords([$never])->assertCanNotSeeTableRecords([$old, $new])
            ->removeTableFilter('segment')->assertCanSeeTableRecords([$new, $old, $never]);
    }

    private function customer(string $name, ?string $date = null): Customer
    {
        $actor = $this->member->user;
        $customer = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => $name]);
        if (! $date) {
            return $customer;
        }

        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'laboratory', 'requires_asset' => false]);
        $order = WorkOrderFixture::accepted($actor, [
            'customer_id' => $customer->id, 'scope' => 'Inspeção', 'direct_reason' => 'Teste', 'coordinator_membership_id' => $this->member->id,
            'items' => [['service_id' => $service->id, 'quantity' => '1', 'planned_mode' => 'laboratory']],
        ]);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), [
            'mode' => 'laboratory', 'service_id' => $service->id, 'quantity' => '1',
            'status' => 'performed', 'performed_on' => $date, 'technical' => ['results' => 'Concluído'],
        ]);

        return $customer;
    }
}
