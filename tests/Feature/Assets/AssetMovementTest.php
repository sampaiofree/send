<?php

namespace Tests\Feature\Assets;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Custody\RecordAssetCustody;
use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\ServiceCases\ItemEquipment;
use App\Actions\WorkOrders\CancelWorkOrder;
use App\Actions\WorkOrders\RecordFinalDisposition;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Enums\AssetCustodyEventType as Event;
use App\Enums\PermissionKey as Key;
use App\Models\Asset;
use App\Models\CustomerRequest;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use App\Services\Assets\AssetMovement;
use App\Services\Authorization\AuthorizationTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\AssetFixture;
use Tests\Fixtures\WorkOrderFixture;

class AssetMovementTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private AssetMovement $movement;

    private Asset $asset;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-09-01 02:59:00 UTC'));
        $this->member = TenantMembership::factory()->create();
        $this->activate($this->member);
        $this->roleFor($this->member, Key::CustomersManage, Key::AssetsManage, Key::AssetsViewMovement,
            Key::AssetTypesManage, Key::WorkOrdersManage, Key::WorkOrdersRelease, Key::WorkOrdersCancel, Key::WorkOrdersReconcile, Key::ExecutionsRecord,
            Key::CustodyRecord, Key::CustomerRequestsView, Key::CustomerRequestsManage, Key::CustomerRequestsCancel);
        $user = $this->member->user;
        $customer = app(ManageCustomers::class)->save($user, null, [
            'person_type' => 'company', 'legal_name' => 'Cliente fictício',
            'new_contacts' => [['name' => 'Pessoa fictícia']],
        ]);
        $type = app(SaveAssetType::class)->execute($user, null, ['name' => 'Manômetro', 'active' => true, 'fields' => []]);
        $this->asset = AssetFixture::existing(['customer_id' => $customer->id, 'asset_type_id' => $type->id]);
        $this->service = Service::factory()->create(['active' => true, 'execution_modes' => 'laboratory', 'requires_asset' => true, 'requires_document' => true]);
        $this->service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $this->movement = app(AssetMovement::class);
    }

    public function test_isolation_and_permissions_are_enforced_for_totals_and_details(): void
    {
        $user = $this->member->user;
        $this->assertSame(1, $this->movement->counts($user)['total']);
        $this->assertSame('Sem movimentação física', $this->movement->query($user, 'total')->sole()->movement_reason);
        $this->assertFalse($this->movement->query($user, 'unknown')->exists());
        foreach ([Key::AssetsManage, Key::AssetsViewMovement] as $key) {
            $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
            $this->activate($viewer);
            $this->roleFor($viewer, $key);
            $this->assertDenied(fn () => $this->movement->counts($viewer->user));
            $this->assertDenied(fn () => $this->movement->query($viewer->user));
        }

        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, Key::AssetsManage, Key::AssetsViewMovement);
        $this->assertDenied(fn () => $this->movement->counts($user));
        $this->assertSame(0, array_sum($this->movement->counts($other->user)));
        $this->assertFalse($this->movement->query($other->user, 'total')->exists());
    }

    public function test_request_receipt_return_and_reentry_follow_local_calendar_and_latest_event(): void
    {
        $user = $this->member->user;
        $requests = app(ManageCustomerRequests::class);
        $request = $requests->save($user, ['customer_id' => $this->asset->customer_id, 'items' => []]);
        $this->record($request, Event::Received, '2026-08-30 23:59:59');
        $this->assertSame(0, $this->movement->counts($user)['received_today']);
        $this->record($request, Event::ConditionChecked, '2026-08-31 00:00:00');
        $row = $this->movement->query($user)->sole();
        $this->assertSame($request->id, $row->request_id);
        $this->assertSame('2026-08-31 02:59:59', $row->received_at->toDateTimeString());
        $this->assertSame('Solicitação sem proposta', $row->movement_reason);
        $this->record($request, Event::Released);
        $this->assertSame($this->asset->id, $this->movement->query($user, 'awaiting_return')->sole()->id);
        $this->record($request, Event::Returned);
        $this->assertSame(0, $this->movement->counts($user)['inside']);
        $this->assertSame(1, $this->movement->counts($user)['returned']);
        $this->record($request, Event::Received);
        $this->record($request, Event::Returned);
        $this->record($request, Event::Received);
        $requests->cancel($user, $request, 1, 'Desistência fictícia');
        $row = $this->movement->query($user)->sole();
        $this->assertSame('Solicitação cancelada · devolução pendente', $row->movement_reason);
        $this->assertTrue($row->received_at->equalTo($row->returned_at));
        $this->assertMetrics(['total', 'inside', 'received_today', 'returned_today']);
    }

    public function test_cancelled_order_preserves_custody_until_return_without_reopening_expectation(): void
    {
        $user = $this->member->user;
        $order = $this->order();
        $ticket = WorkOrderFixture::attachCase($order)->refresh();
        $this->assertSame($ticket->display_number, $this->movement->query($user, 'awaiting_receipt')->sole()->case_number);
        $this->record($order, Event::Received);
        $this->assertSame('OS em planejamento', $this->movement->query($user)->sole()->movement_reason);
        app(CancelWorkOrder::class)->execute($user, $ticket->id, $ticket->version, null, 'Desistência fictícia');
        $this->assertSame('OS cancelada · devolução pendente', $this->movement->query($user)->sole()->movement_reason);
        $this->record($order->refresh(), Event::Returned);
        $this->assertMetrics(['total', 'returned', 'received_today', 'returned_today']);
    }

    public function test_two_services_share_one_entry_and_distinguish_assignment_execution_and_document_obligations(): void
    {
        $user = $this->member->user;
        $other = Service::factory()->create(['active' => true, 'execution_modes' => 'laboratory', 'requires_asset' => true, 'requires_document' => false]);
        $other->assetTypeLinks()->create(['asset_type_id' => $this->asset->asset_type_id]);
        $order = $this->order($other);
        $this->assertMetrics(['total', 'awaiting_receipt']);
        $this->record($order, Event::Received);
        $order = app(ReleaseWorkOrder::class)->execute($user, $order, $order->fingerprint());
        $this->assertMetrics(['total', 'inside', 'received_today', 'awaiting_execution']);
        $execution = app(RecordExecutionItem::class);
        $data = ['asset_id' => $this->asset->id, 'quantity' => '1', 'mode' => 'laboratory'];
        $finished = ['status' => 'performed', 'classification' => 'non_accredited', 'performed_on' => '2026-08-31', 'technical' => ['results' => 'Teste']];
        $item = $execution->create($user, $order, (string) Str::uuid(), $data + ['service_id' => $this->service->id] + $finished);
        $this->assertMetrics(['total', 'inside', 'received_today', 'awaiting_execution', 'awaiting_certification']);
        $started = ['started_at' => '2026-08-31 12:00:00'];
        $second = $execution->create($user, $order, (string) Str::uuid(), $data + ['service_id' => $other->id, 'status' => 'in_progress'] + $started);
        $this->assertMetrics(['total', 'inside', 'received_today', 'in_progress', 'awaiting_certification']);
        $execution->update($user, $second, $execution->fingerprint($second), $finished + $started + ['ended_at' => '2026-08-31 12:10:00']);
        $this->assertSame('Aguardando certificação', $this->movement->query($user)->sole()->movement_reason);
        app(RecordFinalDisposition::class)->execute($user, $order, $order->current_released_revision_id, 'document', $item->id, [
            'disposition' => 'waived', 'reason' => 'Dispensa fictícia', 'authorized_by_name' => 'Cliente fictício',
            'method' => 'email', 'reference' => 'DEMO', 'occurred_at' => '2026-08-31 13:00:00',
        ]);
        $this->assertMetrics(['total', 'inside', 'received_today']);
        $this->assertSame('Serviço concluído · sem documento pendente', $this->movement->query($user)->sole()->movement_reason);
        $this->record($order, Event::Returned);
        $this->assertMetrics(['total', 'received_today', 'returned_today', 'returned']);
    }

    public function test_only_active_laboratory_assignments_are_expected_even_across_conversion(): void
    {
        $user = $this->member->user;
        $this->member->tenant->service_case_format = ['initial_counter' => 1, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1];
        $this->member->tenant->save();
        $this->activate($this->member);
        $this->roleFor($this->member, Key::ProposalsManage, Key::CustomerRequestsConvert);
        $requests = app(ManageCustomerRequests::class);
        $field = Service::factory()->create(['active' => true, 'execution_modes' => 'field', 'requires_asset' => true]);
        $field->assetTypeLinks()->create(['asset_type_id' => $this->asset->asset_type_id]);
        $external = AssetFixture::existing($this->asset->only('customer_id', 'asset_type_id'));
        $request = $requests->save($user, [
            'customer_id' => $this->asset->customer_id,
            'customer_contact_id' => $this->asset->customer->contacts()->sole()->id,
            'items' => [
                ['service_id' => $this->service->id, 'quantity' => 20],
                ['service_id' => $field->id, 'quantity' => 1, 'asset_id' => $external->id, 'asset_type_version_id' => $external->asset_type_version_id],
            ],
        ]);
        $this->assertSame(0, $this->movement->counts($user)['awaiting_receipt']);
        $line = $request->items->first();
        $transaction = app(AuthorizationTransaction::class);
        $transaction->run(fn () => ItemEquipment::add($line, [$this->asset->id]));
        $this->assertSame($this->asset->id, $this->movement->query($user, 'awaiting_receipt')->sole()->id);
        $transaction->run(fn () => ItemEquipment::remove($line, [$this->asset->id]));
        $this->assertSame(0, $this->movement->counts($user)['awaiting_receipt']);
        $transaction->run(fn () => ItemEquipment::add($line, [$this->asset->id]));
        $request = $requests->submit($user, $request, 1);
        $ticket = ServiceCase::whereCustomerRequestId($request->id)->sole();
        app(ConvertCustomerRequest::class)->start($user, $ticket);
        $row = $this->movement->query($user, 'awaiting_receipt')->sole();
        $this->assertSame($this->asset->id, $row->id);
        $this->assertSame($ticket->id, $row->case_id);
        $this->record($request, Event::Received);
        $this->assertSame('Proposta sem aceite', $this->movement->query($user)->sole()->movement_reason);
        $this->record($request, Event::Returned);
        $this->assertSame(0, $this->movement->counts($user)['awaiting_receipt']);
    }

    private function assertMetrics(array $active): void
    {
        $user = $this->member->user;
        $counts = $this->movement->counts($user);
        $this->assertEqualsCanonicalizing($active, array_keys(array_filter($counts)));
        foreach ($counts as $metric => $count) {
            $this->assertSame((int) in_array($metric, $active, true), $count, $metric);
            $this->assertSame($count ? [$this->asset->id] : [], $this->movement->query($user, $metric)->get()->modelKeys(), $metric);
        }
    }

    private function order(?Service $other = null): WorkOrder
    {
        $items = [];
        foreach (array_filter([$this->service, $other]) as $service) {
            $items[] = ['service_id' => $service->id, 'asset_id' => $this->asset->id, 'quantity' => '1', 'planned_mode' => 'laboratory'];
        }

        return WorkOrderFixture::accepted($this->member->user, [
            'customer_id' => $this->asset->customer_id, 'coordinator_membership_id' => $this->member->id,
            'direct_reason' => 'Teste', 'scope' => 'Calibração fictícia', 'items' => $items,
        ]);
    }

    private function record(CustomerRequest|WorkOrder $source, Event $type, string $time = '2026-08-31 10:00:00'): void
    {
        app(RecordAssetCustody::class)->execute($this->member->user, $source, (string) Str::uuid(), $type, [
            'asset_ids' => [$this->asset->id], 'occurred_at' => $time, 'condition_notes' => 'Conferência fictícia',
        ]);
    }
}
