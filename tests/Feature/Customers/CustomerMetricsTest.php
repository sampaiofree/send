<?php

namespace Tests\Feature\Customers;

use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\WorkOrders\CancelWorkOrder;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Enums\PermissionKey as Key;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\TenantMembership;
use App\Services\Customers\CustomerMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\WorkOrderFixture;

class CustomerMetricsTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private CustomerMetrics $metrics;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = TenantMembership::factory()->create();
        $this->activate($this->member);
        $this->roleFor($this->member, Key::CustomersManage, Key::CustomersViewRetention, Key::WorkOrdersManage,
            Key::WorkOrdersRelease, Key::WorkOrdersCancel, Key::ExecutionsRecord, Key::CustomerRequestsView,
            Key::CustomerRequestsManage, Key::CustomerRequestsConvert, Key::ProposalsManage);
        $this->service = Service::factory()->create(['active' => true, 'requires_asset' => false, 'execution_modes' => 'field']);
        $this->metrics = app(CustomerMetrics::class);
    }

    public function test_counts_match_customer_filters_on_exclusive_local_calendar_boundaries(): void
    {
        // Still August 31 in São Paulo. The six-month boundary is the last day of February.
        $this->travelTo(CarbonImmutable::parse('2026-09-01 02:59:00 UTC'));
        $actor = $this->member->user;
        $recent = $this->served('2026-03-01', '2023-12-01');
        $six = $this->served('2026-02-28');
        $twelve = $this->served('2025-08-31');
        $twentyFour = $this->served('2024-08-31');
        $older = $this->served('2024-08-30');
        $new = $this->customer();
        app(ManageCustomers::class)->changeStatus($actor, $older, false);

        $allServed = [$recent->id, $six->id, $twelve->id, $twentyFour->id, $older->id];
        $expected = [
            'total' => [...$allServed, $new->id],
            'awaiting_proposal' => [],
            'in_service' => $allServed,
            'served' => $allServed,
            'never_hired' => [$new->id],
            'inactive_6_12' => [$six->id],
            'inactive_12_24' => [$twelve->id, $twentyFour->id],
            'inactive_over_24' => [$older->id],
        ];
        $this->assertSame(array_map('count', $expected), $this->metrics->counts($actor));
        foreach ($expected as $metric => $ids) {
            $this->assertSame($ids, $this->metrics->filter($actor, Customer::query(), $metric)->orderBy('customers.id')->get()->modelKeys(), $metric);
        }
        $served = $this->metrics->filter($actor, Customer::query()->where('active', true), 'served')->orderBy('last_service_date')->get();
        $this->assertSame(['2024-08-31', '2025-08-31', '2026-02-28', '2026-03-01'], $served->pluck('last_service_date')->all());
        $this->assertFalse($this->metrics->filter($actor, Customer::query(), 'unknown')->exists());
    }

    public function test_contracts_and_requests_preserve_history_and_do_not_duplicate_customers(): void
    {
        $actor = $this->member->user;
        $accepted = $this->customer();
        $legacy = $this->customer();
        WorkOrderFixture::legacy($actor, $this->plan($legacy));
        $order = WorkOrderFixture::accepted($actor, $this->plan($accepted));
        $case = WorkOrderFixture::attachCase($order)->refresh();
        $this->assertSame(1, $this->metrics->counts($actor)['in_service']);
        app(CancelWorkOrder::class)->execute($actor, $case->id, $case->version, null, 'Desistência fictícia');
        $this->assertSame(0, $this->metrics->counts($actor)['in_service']);
        $this->assertSame([$legacy->id], $this->metrics->filter($actor, Customer::query(), 'never_hired')->get()->modelKeys());

        $requests = app(ManageCustomerRequests::class);
        $draft = fn (Customer $customer) => $requests->save($actor, [
            'customer_id' => $customer->id, 'customer_contact_id' => $customer->contacts()->sole()->id,
            'items' => [['description' => 'Consulta fictícia', 'quantity' => '1']],
        ]);
        $draft($legacy);
        foreach ([$accepted, $accepted, $legacy] as $customer) {
            $request = $requests->submit($actor, $draft($customer), 1);
        }
        $this->assertSame(2, $this->metrics->counts($actor)['awaiting_proposal']);
        app(ConvertCustomerRequest::class)->start($actor, ServiceCase::whereCustomerRequestId($request->id)->sole());
        $counts = $this->metrics->counts($actor);
        $this->assertSame(1, $counts['awaiting_proposal']);
        $this->assertSame(0, $counts['served']);
        $this->assertSame([$accepted->id], $this->metrics->filter($actor, Customer::query(), 'awaiting_proposal')->get()->modelKeys());
    }

    public function test_both_operations_require_both_permissions_and_tenant_membership(): void
    {
        $this->served('2024-03-01');
        foreach ([Key::CustomersManage, Key::CustomersViewRetention] as $key) {
            $restricted = TenantMembership::factory()->for($this->member->tenant)->create();
            $this->activate($restricted);
            $this->roleFor($restricted, $key);
            $this->assertDenied(fn () => $this->metrics->counts($restricted->user));
            $this->assertDenied(fn () => $this->metrics->filter($restricted->user, Customer::query(), 'served')->get());
        }
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, Key::CustomersManage, Key::CustomersViewRetention);
        $this->assertDenied(fn () => $this->metrics->counts($this->member->user));
        $this->assertSame(0, array_sum($this->metrics->counts($other->user)));
        $this->assertFalse($this->metrics->filter($other->user, Customer::query(), 'served')->exists());
    }

    public function test_newer_unperformed_visit_and_additional_order_keep_last_service_date(): void
    {
        $actor = $this->member->user;
        $customer = $this->served('2023-07-01');
        $plan = $this->plan($customer);
        $order = WorkOrderFixture::accepted($actor, $plan);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), [
            'mode' => 'field', 'customer_location_id' => $plan['default_location_id'], 'service_id' => $this->service->id,
            'planned_item_id' => $order->releasedRevision->items()->sole()->id, 'quantity' => '1',
            'status' => 'not_performed', 'performed_on' => '2025-12-12', 'non_execution_reason' => 'Sem acesso ao local.',
        ]);

        $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($viewer);
        $this->roleFor($viewer, Key::CustomersManage, Key::CustomersViewRetention);
        $counts = $this->metrics->counts($viewer->user);
        $this->assertSame(1, $counts['in_service']);
        $this->assertSame(1, $counts['served']);
        $this->assertSame('2023-07-01', $this->metrics->filter($viewer->user, Customer::query(), 'served')->sole()->last_service_date);
        $this->assertFalse($viewer->user->can('view', $order));
    }

    private function customer(): Customer
    {
        return app(ManageCustomers::class)->save($this->member->user, null, [
            'person_type' => 'company', 'legal_name' => 'Cliente fictício',
            'new_contacts' => [['name' => 'Pessoa fictícia']],
            'new_locations' => [['name' => 'Unidade fictícia', 'type' => 'site']],
        ]);
    }

    private function plan(Customer $customer): array
    {
        return [
            'customer_id' => $customer->id, 'direct_reason' => 'Teste', 'scope' => 'Inspeção',
            'coordinator_membership_id' => $this->member->id, 'default_location_id' => $customer->locations()->sole()->id,
            'items' => [['service_id' => $this->service->id, 'quantity' => '3', 'planned_mode' => 'field']],
        ];
    }

    private function served(string ...$dates): Customer
    {
        $actor = $this->member->user;
        $customer = $this->customer();
        $plan = $this->plan($customer);
        $order = WorkOrderFixture::accepted($actor, $plan);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        foreach ($dates as $date) {
            app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), [
                'mode' => 'field', 'customer_location_id' => $plan['default_location_id'], 'service_id' => $this->service->id,
                'quantity' => '1', 'status' => 'performed', 'performed_on' => $date, 'technical' => ['results' => 'Teste'],
            ]);
        }

        return $customer;
    }
}
