<?php

namespace Tests\Feature\Executions;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Executions\LinkExecutionAsset;
use App\Actions\Executions\ManageExecutionItem;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\WorkOrders\RecordFinalDisposition;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Enums\PermissionKey;
use App\Filament\Support\ExecutionBoard;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\AssetFixture;
use Tests\Fixtures\WorkOrderFixture;

class ExecutionBoardTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private WorkOrder $order;

    private ServiceCase $case;

    private int $location;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease, PermissionKey::CustomersManage,
            PermissionKey::AssetTypesManage, PermissionKey::AssetsManage, PermissionKey::ExecutionsRecord);
        $customer = app(ManageCustomers::class)->save($member->user, null, [
            'person_type' => 'company', 'legal_name' => 'Cliente fictício', 'new_locations' => [['name' => 'Unidade demo', 'type' => 'site']],
        ]);
        $this->location = $customer->locations()->sole()->id;
        $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Manômetro fictício', 'active' => true, 'fields' => []]);
        $physical = Service::factory()->create(['name' => 'Calibração', 'active' => true, 'execution_modes' => 'field', 'requires_asset' => true]);
        $physical->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $hours = Service::factory()->create(['name' => 'Consultoria', 'active' => true, 'execution_modes' => 'field', 'requires_asset' => false]);
        $order = WorkOrderFixture::accepted($member->user, [
            'customer_id' => $customer->id, 'direct_reason' => 'Demo', 'scope' => 'Atendimento fictício',
            'coordinator_membership_id' => $member->id, 'default_location_id' => $this->location,
            'items' => [
                ['service_id' => $physical->id, 'asset_type_id' => $type->id, 'quantity' => '3', 'planned_mode' => 'field'],
                ['service_id' => $hours->id, 'quantity' => '2.500', 'planned_mode' => 'field'],
                ['service_id' => $physical->id, 'asset_type_id' => $type->id, 'quantity' => '1000003', 'description' => 'Lote especial', 'planned_mode' => 'field'],
            ],
        ]);
        $this->order = app(ReleaseWorkOrder::class)->execute($member->user, $order, $order->fingerprint());
        $this->case = ServiceCase::create([
            'customer_id' => $customer->id, 'owner_id' => $member->id, 'work_order_id' => $order->id,
            'display_number' => 'TESTE-01', 'normalized_number' => 'TESTE01', 'origin_key' => (string) Str::uuid(),
        ]);
    }

    public function test_planned_units_are_paginated_without_creating_executions_or_rounding_fractions(): void
    {
        $first = ExecutionBoard::table($this->case, $this->order);
        $this->assertSame(1000007, $first['counts']['pending']);
        $this->assertCount(10, $first['rows']);
        $this->assertCount(10, $first['rows']->pluck('key')->unique());
        $this->assertSame(['Calibração', 'Calibração', 'Calibração', 'Consultoria'], $first['rows']->take(4)->pluck('service')->all());
        $this->assertSame(['1.000', '1.000', '1.000', '2.500'], $first['rows']->take(4)->pluck('quantity')->all());
        $this->assertTrue($first['rows'][0]['requiresAsset']);
        $this->assertFalse($first['rows'][3]['requiresAsset']);
        $this->assertSame(1000003, ExecutionBoard::table($this->case, $this->order, search: 'lote especial')['total']);
        $last = ExecutionBoard::table($this->case, $this->order, page: PHP_INT_MAX);
        $this->assertSame(100001, $last['page']);
        $this->assertCount(7, $last['rows']);
        $this->assertEmpty($last['rows']->pluck('key')->intersect($first['rows']->pluck('key')));
        $this->assertFalse($this->order->executionItems()->exists());

        $other = clone $this->case;
        $other->work_order_id = null;
        $this->assertDenied(fn () => ExecutionBoard::table($other, $this->order));
        $this->activate(TenantMembership::factory()->create());
        $this->assertDenied(fn () => ExecutionBoard::table($this->case, $this->order));
    }

    public function test_asset_and_owner_filters_track_claim_release_and_cancel_without_duplicate_units(): void
    {
        $actor = $this->member->user;
        $line = $this->order->releasedRevision->items()->firstOrFail();
        $asset = AssetFixture::existing([
            'customer_id' => $this->order->customer_id, 'asset_type_id' => $line->asset_type_id, 'status' => 'active',
            'tag' => 'MAN-01', 'serial_number' => 'SERIE-08',
        ]);
        app(LinkExecutionAsset::class)->execute($actor, $this->order, $line->id, $asset->id);
        $linked = ExecutionBoard::table($this->case, $this->order, search: 'serie-08')['rows']->sole();
        $this->assertSame($asset->id, $linked['asset']);
        $this->assertNull($linked['item']);
        $record = app(RecordExecutionItem::class);
        $manage = app(ManageExecutionItem::class);
        $item = $record->create($actor, $this->order, (string) Str::uuid(), [
            'mode' => 'field', 'customer_location_id' => $this->location, 'service_id' => $line->service_id,
            'planned_item_id' => $line->id, 'asset_id' => $asset->id, 'quantity' => '1',
            'status' => 'in_progress', 'started_at' => '2025-01-03 12:00:00', 'technical' => [],
        ]);
        $started = ExecutionBoard::table($this->case, $this->order);
        $this->assertSame(1000007, $started['total']);
        $this->assertSame(1, $started['counts']['in_progress']);
        $this->assertSame(1, $started['counts']['mine']);
        $this->assertSame([$this->member->id => $actor->name], $started['responsibles']);
        $this->assertSame($item->id, ExecutionBoard::table($this->case, $this->order, 'mine', $actor->name)['rows']->sole()['item']->id);
        $this->assertSame(1, ExecutionBoard::table($this->case, $this->order, responsible: (string) $this->member->id)['total']);
        $this->assertSame(0, ExecutionBoard::table($this->case, $this->order, 'in_progress', responsible: '0')['total']);

        $queued = $manage->run($actor, $item, $record->fingerprint($item), 'release');
        $waiting = ExecutionBoard::table($this->case, $this->order, 'queue', 'man-01', responsible: '0');
        $this->assertSame(0, $waiting['counts']['mine']);
        $this->assertNull($waiting['rows']->sole()['responsible']);
        $claimed = $manage->run($actor, $queued, $record->fingerprint($queued), 'claim');
        $manage->run($actor, $claimed, $record->fingerprint($claimed), 'cancel', ['reason' => 'Seleção indevida']);
        $after = ExecutionBoard::table($this->case, $this->order, 'cancelled', 'MAN-01');
        $this->assertTrue($after['rows']->sole()['canCorrect']);
        $this->assertSame(1, $after['counts']['pending']);
    }

    public function test_link_requires_execution_rights_current_tenant_and_a_compatible_customer_asset(): void
    {
        $line = $this->order->releasedRevision->items()->firstOrFail();
        $link = app(LinkExecutionAsset::class);
        $other = app(ManageCustomers::class)->save($this->member->user, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente']);
        $foreign = AssetFixture::existing([
            'customer_id' => $other->id, 'asset_type_id' => $line->asset_type_id, 'status' => 'active', 'tag' => 'FORA',
        ]);
        try {
            $link->execute($this->member->user, $this->order, $line->id, $foreign->id);
            $this->fail('Um vínculo de outro cliente foi aceito.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('asset_id', $e->errors());
        }
        $this->assertFalse($line->equipmentLinks()->exists());
        $this->assertFalse($this->order->executionItems()->exists());

        $reader = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($reader);
        $this->roleFor($reader, PermissionKey::WorkOrdersManage);
        $this->assertDenied(fn () => $link->execute($reader->user, $this->order, $line->id, $foreign->id));
        $anotherTenant = TenantMembership::factory()->create();
        $this->activate($anotherTenant);
        $this->roleFor($anotherTenant, PermissionKey::ExecutionsRecord);
        $this->assertDenied(fn () => $link->execute($anotherTenant->user, $this->order, $line->id, $foreign->id));
    }

    public function test_repetition_retains_history_and_consumes_only_the_original_fraction(): void
    {
        $line = $this->order->releasedRevision->items()->get()[1];
        $data = [
            'mode' => 'field', 'customer_location_id' => $this->location, 'service_id' => $line->service_id,
            'planned_item_id' => $line->id, 'quantity' => '1.250', 'status' => 'performed',
            'performed_on' => '2025-01-03', 'technical' => ['results' => 'Resultado fictício'],
        ];
        $record = app(RecordExecutionItem::class);
        $first = $record->create($this->member->user, $this->order, (string) Str::uuid(), $data);
        $record->create($this->member->user, $this->order, (string) Str::uuid(), [
            'repeated_from_item_id' => $first->id, 'quantity' => '0.750', 'difference_reason' => 'Repetição solicitada',
        ] + $data);
        $table = ExecutionBoard::table($this->case, $this->order, search: 'Consultoria');
        $this->assertSame(['1.250', '0.750', '1.250'], $table['rows']->pluck('quantity')->all());
        $this->assertSame(2, $table['counts']['performed']);
        $this->assertSame(1, $table['counts']['pending']);
    }

    public function test_waiver_removes_only_planned_balance_and_an_additional_occurrence_keeps_its_own_row(): void
    {
        $this->roleFor($this->member, PermissionKey::WorkOrdersReconcile);
        $line = $this->order->releasedRevision->items()->get()[1];
        app(RecordFinalDisposition::class)->execute($this->member->user, $this->order, $line->work_order_revision_id, 'planning', $line->id, [
            'disposition' => 'waived', 'quantity' => '2.500', 'expected_remaining' => '2.500',
            'reason' => 'Dispensa registrada', 'authorized_by_name' => 'Cliente fictício',
            'occurred_at' => '2025-01-02 10:00:00', 'method' => 'email', 'reference' => 'REF-01',
        ]);
        $this->assertSame(0, ExecutionBoard::table($this->case, $this->order, search: 'Consultoria')['total']);
        $extra = app(RecordExecutionItem::class)->create($this->member->user, $this->order, (string) Str::uuid(), [
            'mode' => 'field', 'customer_location_id' => $this->location, 'service_id' => $line->service_id,
            'additional' => true, 'difference_reason' => 'Atividade adicional autorizada', 'quantity' => '0.500',
            'status' => 'in_progress', 'started_at' => '2025-01-03 12:00:00',
        ]);
        $row = ExecutionBoard::table($this->case, $this->order, search: 'Consultoria')['rows']->sole();
        $this->assertNull($row['line']);
        $this->assertSame($extra->id, $row['item']->id);
        $this->assertSame('0.500', $row['quantity']);
    }
}
