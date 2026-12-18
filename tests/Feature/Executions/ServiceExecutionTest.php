<?php

namespace Tests\Feature\Executions;

use App\Actions\Customers\ManageCustomers;
use App\Actions\Executions\RecordServiceExecution;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Actions\WorkOrders\SaveDirectWorkOrder;
use App\Enums\PermissionKey;
use App\Enums\ServiceExecutionStatus;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\WorkOrderResource\Pages\ListWorkOrders;
use App\Filament\Resources\WorkOrderResource\Pages\ServiceExecutionPage;
use App\Filament\Resources\WorkOrderResource\Pages\ViewWorkOrder;
use App\Models\Role;
use App\Models\Service;
use App\Models\ServiceExecution;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;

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
        $this->draft = app(SaveDirectWorkOrder::class)->execute($this->manager->user, $plan);
        $order = app(SaveDirectWorkOrder::class)->execute($this->manager->user, $plan);
        $this->order = app(ReleaseWorkOrder::class)->execute($this->manager->user, $order, $order->fingerprint(), ['authorized_by_name' => 'Lia Demo', 'method' => 'email', 'reference' => 'REF-DEMO', 'occurred_at' => '2025-01-02 10:30:00']);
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
        Livewire::test(ServiceExecutionPage::class, ['record' => $this->order->id])->fillForm($this->input + ['started_at' => '2025-01-03 09:00:00'])
            ->call('save')->assertHasNoFormErrors()->assertRedirect();
        $visit = $this->order->executions()->sole();
        Livewire::test(ServiceExecutionPage::class, ['record' => $this->order->id, 'visit' => $visit->id])->assertSee('Detalhes do atendimento')
            ->callAction('completed', ['ended_at' => '2025-01-03 11:00:00'])->assertHasNoActionErrors();
        $this->assertSame(ServiceExecutionStatus::Completed, $visit->refresh()->status);
        Livewire::test(ViewWorkOrder::class, ['record' => $this->order->id])->set('tab', 'executions')->assertSee('Unidade demo')->assertSee('Concluída');
        Livewire::test(ListWorkOrders::class)->filterTable('mine')->assertCanSeeTableRecords([$this->order]);
        $this->roleFor($this->technician, PermissionKey::AuditView);
        Livewire::test(ViewWorkOrder::class, ['record' => $this->order->id])->set('tab', 'history')->assertSee('Atendimento registrado')->assertSee('Atendimento atualizado');
    }

    public function test_visit_form_discard_in_browser(): void
    {
        $this->actingAs($this->technician->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->technician->tenant);
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));

        $fixture = $this->get('/app/'.$this->technician->tenant->slug.'/work-orders/'.$this->order->id.'/execucoes')
            ->assertOk()->assertSee('id="discard-changes"', false)->getContent();
        $process = new Process(
            ['node', base_path('tests/Browser/discard-changes.cjs')],
            base_path(),
            config('documents.chrome_path') ? ['PUPPETEER_EXECUTABLE_PATH' => config('documents.chrome_path')] : null,
            json_encode(['visit' => $fixture], JSON_THROW_ON_ERROR),
            60,
        );
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
    }
}
