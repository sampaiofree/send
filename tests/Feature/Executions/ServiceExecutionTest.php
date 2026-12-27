<?php

namespace Tests\Feature\Executions;

use App\Actions\Customers\ManageCustomers;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\Executions\RecordServiceExecution;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Enums\ExecutionItemStatus;
use App\Enums\PermissionKey;
use App\Enums\ServiceExecutionStatus;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\WorkOrderResource\Pages\ListWorkOrders;
use App\Filament\Resources\WorkOrderResource\Pages\ServiceExecutionItemPage;
use App\Filament\Resources\WorkOrderResource\Pages\ViewWorkOrder;
use App\Models\Role;
use App\Models\Service;
use App\Models\ServiceExecution;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\WorkOrderFixture;

class ServiceExecutionTest extends AuthorizationTestCase
{
    private TenantMembership $manager;

    private TenantMembership $technician;

    private WorkOrder $order;

    private WorkOrder $draft;

    private array $input;

    private Role $technicianRole;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = TenantMembership::factory()->create();
        $this->activate($this->manager);
        $this->roleFor($this->manager, PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease, PermissionKey::CustomersManage);
        $this->technician = TenantMembership::factory()->for($this->manager->tenant)->create();
        $this->technicianRole = $this->roleFor($this->technician, PermissionKey::ExecutionsRecord);
        $customer = app(ManageCustomers::class)->save($this->manager->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente fictício', 'new_locations' => [['name' => 'Unidade demo', 'type' => 'site']]]);
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'field', 'requires_asset' => false]);
        $plan = ['customer_id' => $customer->id, 'direct_reason' => 'Contrato demo', 'scope' => 'Inspeção fictícia', 'coordinator_membership_id' => $this->manager->id, 'default_location_id' => $customer->locations()->sole()->id,
            'items' => [['service_id' => $service->id, 'quantity' => '2', 'planned_mode' => 'field']]];
        $this->draft = WorkOrderFixture::accepted($this->manager->user, $plan);
        $order = WorkOrderFixture::accepted($this->manager->user, $plan);
        $this->order = app(ReleaseWorkOrder::class)->execute($this->manager->user, $order, $order->fingerprint());
        $this->activate($this->technician);
        $this->input = ['mode' => 'field', 'responsible_membership_id' => $this->technician->id, 'customer_location_id' => $customer->locations()->sole()->id];
    }

    private function createVisit(array $data = [], ?string $key = null): ServiceExecution
    {
        return app(RecordServiceExecution::class)->create($this->technician->user, $this->order, $key ?? (string) Str::uuid(), $data + $this->input);
    }

    public function test_visits_preserve_plan_and_record_actual_times_and_retries(): void
    {
        $snapshot = $this->order->releasedRevision->snapshot;
        $key = (string) Str::uuid();
        $first = $this->createVisit([], $key);
        $this->assertSame(ServiceExecutionStatus::Open, $first->status);
        $this->assertSame(WorkOrderStatus::Open, $this->order->refresh()->operational_status);
        $this->assertSame($first->id, $this->createVisit([], $key)->id);
        $second = $this->createVisit(['mode' => 'laboratory', 'customer_location_id' => null, 'started_at' => '2025-01-03 09:00:00', 'ended_at' => '2025-01-03 11:00:00']);
        $this->assertSame(ServiceExecutionStatus::Completed, $second->status);
        $this->assertSame('2025-01-03 09:00:00', $second->started_at->setTimezone($this->manager->tenant->timezone)->format('Y-m-d H:i:s'));
        $this->assertTrue($second->created_at->greaterThan($second->ended_at));
        $this->assertSame(WorkOrderStatus::InProgress, $this->order->refresh()->operational_status);
        $this->assertSame($snapshot, $this->order->releasedRevision->snapshot);
        $this->assertSame(2, $this->order->executions()->count());
        $this->assertSame(1, DB::table('activity_logs')->where('tenant_id', $this->order->tenant_id)->where('action', 'work_order.execution_started')->count());
        $action = app(RecordServiceExecution::class);
        $first = $action->transition($this->technician->user, $first, ServiceExecutionStatus::InProgress, '2025-01-03 09:00:00');
        $first = $action->transition($this->technician->user, $first, ServiceExecutionStatus::Completed, '2025-01-03 11:00:00');
        $again = $action->transition($this->technician->user, $first, ServiceExecutionStatus::Completed, '2025-01-03 11:00:00');
        $this->assertSame($first->id, $again->id);
        $this->assertSame(ServiceExecutionStatus::Completed, $again->status);
        try {
            $action->transition($this->technician->user, $first, ServiceExecutionStatus::InProgress, '2025-01-03 09:00:00');
            $this->fail('Completed visit reopened');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('started_at', $exception->errors());
        }
        $this->assertDenied(fn () => $first->update(['notes' => 'Tentativa de sobrescrever']));
        $this->assertDenied(fn () => $first->delete());
        $this->assertDenied(fn () => $this->order->update(['direct_reason' => 'Alteração']));
    }

    public function test_customer_location_requires_external_mode_and_an_active_site(): void
    {
        foreach ([['mode' => 'laboratory'], ['location_kind' => 'customer_location', 'customer_location_id' => null]] as $input) {
            try {
                $this->createVisit($input);
                $this->fail('Invalid customer location accepted');
            } catch (ValidationException $exception) {
                $this->assertSame(['Selecione a modalidade Externo e uma instalação ativa do cliente.'], $exception->errors()['customer_location_id']);
            }
        }
        $this->assertSame(0, $this->order->executions()->count());
    }

    public function test_access_and_dates_and_composite_constraints(): void
    {
        $actor = $this->technician->user;
        $action = app(RecordServiceExecution::class);
        $this->assertTrue($actor->can('view', $this->order));
        $this->assertFalse($actor->can('view', $this->draft));
        $this->assertDenied(fn () => $action->create($actor, $this->draft, (string) Str::uuid(), $this->input));
        $this->assertDenied(fn () => $this->createVisit(['responsible_membership_id' => $this->manager->id]));
        foreach (['ended_at' => ['ended_at' => '2025-01-03 11:00:00'], 'started_at' => ['started_at' => '2999-01-01 00:00:00']] as $field => $input) {
            try {
                $this->createVisit($input);
                $this->fail('Invalid date accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors());
            }
        }
        $visit = $this->createVisit();
        $duplicate = (array) DB::table('service_executions')->where('id', $visit->id)->first();
        unset($duplicate['id']);
        try {
            DB::table('service_executions')->insert($duplicate);
            $this->fail('Duplicate registration key accepted');
        } catch (QueryException $exception) {
            $this->assertSame(1062, $exception->errorInfo[1]);
        }
        $sameTenant = TenantMembership::factory()->for($this->manager->tenant)->create();
        $this->roleFor($sameTenant, PermissionKey::ExecutionsRecord);
        $this->activate($sameTenant);
        $this->assertTrue($sameTenant->user->can('view', $visit));
        $this->assertDenied(fn () => $action->transition($sameTenant->user, $visit, ServiceExecutionStatus::InProgress, '2025-01-03 09:00:00'));
        $this->activate($this->technician);
        $this->technicianRole->update(['active' => false]);
        $this->assertDenied(fn () => $action->transition($actor, $visit, ServiceExecutionStatus::InProgress, '2025-01-03 09:00:00'));
        $other = TenantMembership::factory()->create();
        try {
            DB::table('service_executions')->where('id', $visit->id)->update(['responsible_membership_id' => $other->id]);
            $this->fail('Cross-tenant FK accepted');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
        $this->activate($other);
        $this->roleFor($other, PermissionKey::ExecutionsRecord);
        $this->assertDenied(fn () => $action->create($other->user, $this->order, (string) Str::uuid(), $this->input));
        $this->assertDenied(fn () => $action->transition($other->user, $visit, ServiceExecutionStatus::InProgress, '2025-01-03 09:00:00'));
    }

    public function test_technician_central_and_registration_page(): void
    {
        $this->actingAs($this->technician->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->technician->tenant);
        Livewire::test(ListWorkOrders::class)->assertCanSeeTableRecords([$this->order])->assertCanNotSeeTableRecords([$this->draft]);
        Livewire::test(ViewWorkOrder::class, ['record' => $this->order->id])->assertSee('Execuções registradas')->assertActionVisible('registerExecution');
        $planned = $this->order->releasedRevision->items()->sole();
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $this->order->id, 'planned' => $planned->id])
            ->assertDontSee('Atendimento existente')
            ->fillForm(['status' => 'in_progress', 'started_at' => '2025-01-03 09:00:00'])
            ->call('save')->assertHasNoFormErrors()->assertRedirect();
        $item = $this->order->executionItems()->sole();
        $this->assertSame($this->technician->id, $item->responsible_membership_id);
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $this->order->id, 'item' => $item->id])->assertSee('Execução do serviço')
            ->fillForm(['status' => 'performed', 'classification' => 'non_accredited', 'performed_on' => '2025-01-03', 'ended_at' => '2025-01-03 11:00:00'])
            ->call('save')->assertHasNoFormErrors()->assertRedirect();
        $this->assertSame(ExecutionItemStatus::Performed, $item->refresh()->status);
        Livewire::test(ViewWorkOrder::class, ['record' => $this->order->id])->set('tab', 'executions')
            ->assertSee('Unidade demo')->assertSee('Executado')->assertDontSee('Registrar atendimento')->assertDontSee('heading="Atendimentos"', false);
        Livewire::test(ListWorkOrders::class)->filterTable('mine')->assertCanSeeTableRecords([$this->order]);
        $this->roleFor($this->technician, PermissionKey::AuditView);
        Livewire::test(ViewWorkOrder::class, ['record' => $this->order->id])->set('tab', 'history')->assertSee('Execução de serviço registrada')->assertSee('Execução de serviço atualizada')
            ->assertDontSee('Atendimento registrado');
        $this->get('/app/'.$this->technician->tenant->slug.'/work-orders/'.$this->order->id.'/execucoes')->assertNotFound();
    }

    public function test_responsible_is_authorized_and_context_created_only_with_service(): void
    {
        $actor = $this->technician->user;
        $action = app(RecordExecutionItem::class);
        $planned = $this->order->releasedRevision->items()->sole();
        $data = ['service_id' => $planned->service_id, 'quantity' => '1', 'status' => 'pending'] + $this->input;
        $this->assertDenied(fn () => $action->create($actor, $this->order, (string) Str::uuid(), ['responsible_membership_id' => $this->manager->id] + $data));
        $this->assertSame(0, $this->order->executions()->count());
        $first = $action->create($actor, $this->order, (string) Str::uuid(), $data);
        try {
            $action->create($actor, $this->order, (string) Str::uuid(), ['service_execution_id' => $first->service_execution_id] + $data);
            $this->fail('Manual context accepted');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('service_execution_id', $failure->errors());
        }
        $this->roleFor($this->technician, PermissionKey::WorkOrdersAssign);
        $second = $action->create($actor, $this->order, (string) Str::uuid(), ['responsible_membership_id' => $this->manager->id] + $data);
        $this->assertSame($this->manager->id, $second->responsible_membership_id);
        $this->assertFalse($actor->can('record', $second));
        $this->assertFalse($actor->can('record', $second->execution));
        $this->assertDenied(fn () => $action->create($actor, $this->order, (string) Str::uuid(), ['responsible_membership_id' => $this->manager->id, 'status' => 'in_progress', 'started_at' => '2025-01-03 09:00:00'] + $data));
        $this->assertSame(2, $this->order->executions()->count());
        $this->assertNotSame($first->service_execution_id, $second->service_execution_id);
    }
}
