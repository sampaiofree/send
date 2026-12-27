<?php

namespace Tests\Feature\Executions;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Discrepancies\ReconcileDiscrepancy;
use App\Actions\Executions\ManageExecutionItem;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\Portal\ClaimCustomerPortalInvite;
use App\Actions\Portal\ManageCustomerPortal;
use App\Actions\ServiceCases\ItemEquipment;
use App\Actions\WorkOrders\ManageWorkOrderRevisions;
use App\Actions\WorkOrders\RecordFinalDisposition;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Actions\WorkOrders\ReleaseWorkOrderRevision;
use App\Enums\ExecutionItemStatus;
use App\Enums\PermissionKey;
use App\Filament\Pages\AuditHistory;
use App\Filament\Pages\Overview;
use App\Filament\Resources\AssetResource\Pages\ListAssets;
use App\Filament\Resources\AssetResource\Pages\ViewAsset;
use App\Filament\Resources\WorkOrderResource\Pages\ListWorkOrders;
use App\Filament\Resources\WorkOrderResource\Pages\ServiceExecutionItemPage;
use App\Filament\Resources\WorkOrderResource\Pages\ViewWorkOrder;
use App\Filament\Resources\WorkOrderResource\Pages\WorkOrderRevisionPage;
use App\Models\Asset;
use App\Models\DiscrepancyEvent;
use App\Models\Service;
use App\Models\ServiceExecutionItem;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevision;
use App\Services\Executions\CommercialNotices;
use App\Services\Executions\PlannedItemProgress;
use App\Services\Executions\WorkOrderRevisionDiff;
use App\Services\Files\PrivateFiles;
use App\Services\Interventions\CurrentDueDateQuery;
use App\Services\Interventions\NextIntervention;
use App\Services\WorkOrders\WorkOrderClosureReadiness;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\AssetFixture;
use Tests\Fixtures\WorkOrderFixture;

class ExecutionItemTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private WorkOrder $order;

    private Asset $first;

    private Asset $second;

    private array $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::AssetsManage, PermissionKey::ExecutionsRecord);
        $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente fictício', 'new_locations' => [['name' => 'Unidade demo', 'type' => 'site']]]);
        $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Manômetro fictício', 'active' => true, 'fields' => []]);
        $assetData = ['customer_id' => $customer->id, 'asset_type_id' => $type->id, 'status' => 'active'];
        $this->first = AssetFixture::existing($assetData + ['tag' => 'MAN-A']);
        $this->second = AssetFixture::existing($assetData + ['tag' => 'MAN-B']);
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'field', 'requires_asset' => true]);
        $service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $location = $customer->locations()->sole()->id;
        $plan = ['customer_id' => $customer->id, 'direct_reason' => 'Demo', 'scope' => 'Calibração', 'coordinator_membership_id' => $member->id, 'default_location_id' => $location,
            'items' => [['service_id' => $service->id, 'asset_type_id' => $type->id, 'quantity' => '1', 'planned_mode' => 'field']]];
        $order = WorkOrderFixture::accepted($member->user, $plan);
        $this->order = app(ReleaseWorkOrder::class)->execute($member->user, $order, $order->fingerprint());
        $this->base = ['mode' => 'field', 'customer_location_id' => $location, 'service_id' => $service->id, 'quantity' => '1', 'status' => 'performed', 'performed_on' => '2025-01-03', 'asset_id' => $this->first->id, 'technical' => ['results' => '10,00 bar']];
    }

    public function test_queue_preserves_work_and_rejects_old_fingerprints_even_after_reassignment(): void
    {
        $record = app(RecordExecutionItem::class);
        $manage = app(ManageExecutionItem::class);
        $actor = $this->member->user;
        $input = ['status' => 'in_progress', 'started_at' => '2025-01-03 12:00:00', 'performed_on' => null] + $this->base;
        $item = $record->create($actor, $this->order, (string) Str::uuid(), $input);
        $original = $record->fingerprint($item);
        $queued = $manage->run($actor, $item, $original, 'release');
        $this->assertTrue($queued->queued);
        $this->assertFalse($actor->can('record', $queued));
        $this->assertSame($item->current_technical_record_id, $queued->current_technical_record_id);
        $claimed = $manage->run($actor, $queued, $record->fingerprint($queued), 'claim');
        $this->assertFalse($claimed->queued);
        $this->assertTrue($actor->can('record', $claimed));
        $this->assertSame($item->id, $claimed->id);
        $this->expectException(ValidationException::class);
        $record->update($actor, $item, $original, $input);
    }

    public function test_mistaken_equipment_change_then_cancel_releases_only_own_link(): void
    {
        $record = app(RecordExecutionItem::class);
        $manage = app(ManageExecutionItem::class);
        $actor = $this->member->user;
        $input = ['status' => 'in_progress', 'started_at' => '2025-01-03 12:00:00', 'performed_on' => null, 'technical' => []] + $this->base;
        $item = $record->create($actor, $this->order, (string) Str::uuid(), $input);
        $changed = $manage->run($actor, $item, $record->fingerprint($item), 'change_asset', ['asset_id' => $this->second->id]);
        $this->assertSame($this->second->id, $changed->asset_id);
        $this->assertSame($this->second->id, $changed->plannedItem->equipmentLinks->sole()->asset_id);
        $cancelled = $manage->run($actor, $changed, $record->fingerprint($changed), 'cancel', ['reason' => 'Seleção incorreta']);
        $this->assertSame(ExecutionItemStatus::Cancelled, $cancelled->status);
        $this->assertCount(0, $cancelled->plannedItem->equipmentLinks);
        $this->assertFalse($actor->can('record', $cancelled));
        $new = $record->create($actor, $this->order, (string) Str::uuid(), ['corrects_item_id' => $cancelled->id] + $input);
        $this->assertTrue(DB::table('activity_logs')->where('tenant_id', $new->tenant_id)->where('action', 'service_execution_item.correction_started')->where('subject_id', $new->id)->where('after_data->corrects_item_id', $cancelled->id)->exists());
        $this->assertSame($cancelled->planned_item_id, $new->planned_item_id);
    }

    public function test_supervisor_must_reclaim_and_claim_before_editing_and_change_invalidates_conflict_confirmation(): void
    {
        $record = app(RecordExecutionItem::class);
        $manage = app(ManageExecutionItem::class);
        $input = ['status' => 'in_progress', 'started_at' => '2025-01-03 12:00:00', 'performed_on' => null] + $this->base;
        $item = $record->create($this->member->user, $this->order, (string) Str::uuid(), $input);
        $token = $manage->conflicts($item->asset_id);
        $supervisor = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($supervisor);
        $this->roleFor($supervisor, PermissionKey::ExecutionsRecord, PermissionKey::WorkOrdersAssign);
        $actor = $supervisor->user;
        $this->assertFalse($actor->can('record', $item));
        $this->assertTrue($actor->can('reclaim', $item));
        $this->assertDenied(fn () => $manage->run($actor, $item, $record->fingerprint($item), 'release'));
        $queued = $manage->run($actor, $item, $record->fingerprint($item), 'reclaim', ['reason' => 'Técnico indisponível']);
        $claimed = $manage->run($actor, $queued, $record->fingerprint($queued), 'claim');
        $this->assertSame($supervisor->id, $claimed->responsible_membership_id);
        $this->assertSame($this->member->id, $claimed->created_by_membership_id);
        $this->assertTrue($actor->can('record', $claimed));
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'field', 'requires_asset' => true]);
        $service->assetTypeLinks()->create(['asset_type_id' => $this->first->asset_type_id]);
        $other = ['additional' => true, 'service_id' => $service->id, 'difference_reason' => 'Manutenção adicional'] + $input;
        try {
            $record->create($actor, $this->order, (string) Str::uuid(), ['confirmed_conflicts' => $token] + $other);
            $this->fail('A confirmação antiga não deve autorizar novo trabalho.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('confirmed_conflicts', $failure->errors());
        }
        $next = $record->create($actor, $this->order, (string) Str::uuid(), ['confirmed_conflicts' => $manage->conflicts($item->asset_id)] + $other);
        $this->assertNull($next->planned_item_id);
        $this->assertTrue((bool) $next->discrepancies()->sole()->commercial_addition);
        $this->expectException(ValidationException::class);
        $manage->run($actor, $claimed, $record->fingerprint($claimed), 'change_asset', ['asset_id' => $this->second->id]);
    }

    public function test_location_difference_requires_reason_and_unplanned_location_can_be_completed(): void
    {
        $actor = $this->member->user;
        $action = app(RecordExecutionItem::class);
        $input = array_replace($this->base, ['customer_location_id' => null, 'location_kind' => 'other', 'location_name' => 'Porto fictício']);
        $plan = $this->order->releasedRevision->snapshot;
        try {
            $action->create($actor, $this->order, (string) Str::uuid(), $input);
            $this->fail('Diferença sem motivo aceita.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('difference_reason', $failure->errors());
        }
        $this->assertSame(0, $this->order->executionItems()->count());
        $item = $action->create($actor, $this->order, (string) Str::uuid(), $input + ['difference_reason' => 'Mudança solicitada']);
        $this->assertSame('location_change', $item->discrepancies()->sole()->kind);
        $this->assertSame('Porto fictício', $item->location_snapshot['name']);
        $this->assertSame($plan, $this->order->releasedRevision->snapshot);
        $order = WorkOrderFixture::accepted($actor, [
            'customer_id' => $this->order->customer_id, 'direct_reason' => 'Demo', 'scope' => 'Local a definir',
            'coordinator_membership_id' => $this->member->id, 'items' => [['service_id' => $this->base['service_id'], 'asset_type_id' => $this->first->asset_type_id, 'quantity' => 1, 'planned_mode' => 'field']],
        ]);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $completed = $action->create($actor, $order, (string) Str::uuid(), $input);
        $this->assertCount(0, $completed->discrepancies);
    }

    public function test_open_type_consumes_one_slot_per_equipment_and_preserves_the_plan(): void
    {
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'field', 'requires_asset' => true, 'compatibility_mode' => 'all']);
        $order = $this->releasedOrder([['service_id' => $service->id, 'quantity' => '2', 'planned_mode' => 'field']]);
        $line = $order->releasedRevision->items->sole();
        $this->assertNull($line->asset_type_id);
        $snapshot = $line->planning_snapshot;
        $actual = app(RecordExecutionItem::class)->create($this->member->user, $order, (string) Str::uuid(), ['service_id' => $service->id] + $this->base);
        $this->assertSame($line->id, $actual->planned_item_id);
        $this->assertSame($this->first->id, $line->equipmentLinks()->sole()->asset_id);
        $this->assertSame($snapshot, $line->refresh()->planning_snapshot);
        $progress = app(PlannedItemProgress::class)->calculate($line, $line->coveredExecutions());
        $this->assertSame('1.000', $progress['outstanding']);
    }

    public function test_reserved_slot_does_not_cover_a_different_equipment(): void
    {
        $line = $this->order->releasedRevision->items->sole();
        ItemEquipment::add($line, [$this->second->id]);
        $action = app(RecordExecutionItem::class);
        $data = ['planned_item_id' => $line->id] + $this->base;
        try {
            $action->create($this->member->user, $this->order, (string) Str::uuid(), $data);
            $this->fail('Substituição sem justificativa.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('difference_reason', $failure->errors());
        }
        $actual = $action->create($this->member->user, $this->order, (string) Str::uuid(), $data + ['difference_reason' => 'Outro equipamento em campo.']);
        $this->assertSame('substitution', $actual->discrepancies()->sole()->kind);
        $this->assertSame($this->second->id, $line->equipmentLinks()->sole()->asset_id);
        $this->assertSame('1.000', app(PlannedItemProgress::class)->calculate($line, $line->coveredExecutions())['outstanding']);
    }

    public function test_generic_identification_additional_and_technical_versions(): void
    {
        $action = app(RecordExecutionItem::class);
        $key = (string) Str::uuid();
        $snapshot = $this->order->releasedRevision->snapshot;
        $first = $action->create($this->member->user, $this->order, $key, $this->base);
        $this->assertSame($this->order->releasedRevision->items()->sole()->id, $first->planned_item_id);
        $this->assertCount(0, $first->discrepancies);
        $this->assertSame($first->id, $action->create($this->member->user, $this->order, $key, $this->base)->id);
        $second = $action->create($this->member->user, $this->order, (string) Str::uuid(), ['asset_id' => $this->second->id, 'difference_reason' => 'Adicional encontrado'] + $this->base);
        $this->assertNull($second->planned_item_id);
        $this->assertSame('additional', $second->discrepancies()->sole()->kind);
        $this->assertSame($snapshot, $this->order->releasedRevision->snapshot);
        $this->assertSame('in_progress', $this->order->refresh()->operational_status->value);
        $this->assertSame(2, $this->order->executions()->count());
        $this->assertNotSame($first->service_execution_id, $second->service_execution_id);
        $first = $action->update($this->member->user, $first, $action->fingerprint($first), ['technical' => ['results' => '10,01 bar'], 'change_reason' => 'Transcrição corrigida'] + $this->base);
        $this->assertSame(2, $first->currentTechnicalRecord->version_no);
        $this->assertSame('10,00 bar', $first->technicalRecords()->oldest('version_no')->first()->data['results']);
        $this->assertDenied(fn () => $first->technicalRecords()->first()->update(['data' => []]));
        $this->assertDenied(fn () => $first->delete());
    }

    public function test_twenty_generic_equipment_keep_an_open_balance_after_five_identifications(): void
    {
        $actor = $this->member->user;
        $order = $this->releasedOrder([['service_id' => $this->base['service_id'], 'asset_type_id' => $this->first->asset_type_id, 'quantity' => '20', 'planned_mode' => 'field']]);
        $line = $order->releasedRevision->items()->sole();
        $assets = [$this->first, $this->second];
        foreach (range(3, 5) as $index) {
            $assets[] = AssetFixture::existing(['customer_id' => $order->customer_id, 'asset_type_id' => $this->first->asset_type_id, 'status' => 'active', 'tag' => 'MAN-'.$index]);
        }
        $action = app(RecordExecutionItem::class);
        $occurrences = [];
        foreach ($assets as $index => $asset) {
            $state = match ($index) {
                3 => ['status' => 'pending', 'performed_on' => null],
                4 => ['status' => 'in_progress', 'performed_on' => null, 'started_at' => '2025-01-03 09:00:00'],
                default => [],
            };
            $item = $action->create($actor, $order, (string) Str::uuid(), $state + ['asset_id' => $asset->id] + $this->base);
            $this->assertSame($line->id, $item->planned_item_id);
            $this->assertCount(0, $item->discrepancies);
            $occurrences[] = $item;
        }
        $calculator = app(PlannedItemProgress::class);
        $progress = $calculator->calculate($line, $line->executionItems()->get());
        $this->assertSame('20.000', $progress['planned']);
        $this->assertSame(5, $progress['identified']);
        $this->assertSame('5.000', $progress['allocated']);
        $this->assertSame('3.000', $progress['executed']);
        $this->assertSame('15.000', $progress['available']);
        $this->assertSame('17.000', $progress['outstanding']);

        $repeat = $action->create($actor, $order, (string) Str::uuid(), ['difference_reason' => 'Repetição solicitada pelo cliente', 'repeated_from_item_id' => $occurrences[0]->id, 'planned_item_id' => $line->id] + $this->base);
        $this->assertCount(0, $repeat->discrepancies);
        $absentInput = ['planned_item_id' => $line->id, 'asset_id' => null, 'quantity' => '2', 'status' => 'not_performed', 'performed_on' => null,
            'non_execution_kind' => 'not_found', 'non_execution_reason' => 'Dois equipamentos não localizados nesta visita.'] + $this->base;
        $key = (string) Str::uuid();
        $absent = $action->create($actor, $order, $key, $absentInput);
        $this->assertSame('not_found', $absent->discrepancies()->sole()->kind);
        $this->assertSame('2.000', $absent->discrepancies()->sole()->actual_quantity);
        $this->assertSame($absent->id, $action->create($actor, $order, $key, $absentInput)->id);
        $absent = $action->update($actor, $absent, $action->fingerprint($absent), array_diff_key($absentInput, ['non_execution_kind' => true]));
        $this->assertSame('not_found', $absent->discrepancies()->sole()->kind);
        $progress = $calculator->calculate($line, $line->executionItems()->get());
        $this->assertSame('3.000', $progress['executed']);
        $this->assertSame('15.000', $progress['available']);
        $this->assertSame('17.000', $progress['outstanding']);
        $this->assertSame(7, $progress['occurrences']);
        $this->assertSame(1, $progress['repetitions']);
        $this->assertSame(1, $progress['not_performed']);

        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        Livewire::test(ViewWorkOrder::class, ['record' => $order->id])->set('tab', 'comparison')
            ->assertSee('Planejado × executado')->assertSee('Identificados')->assertSee('Saldo em aberto')
            ->assertSee('Disponível para vincular')->assertSee('Equipamento não localizado')->assertSee('Dois equipamentos não localizados nesta visita.');
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $order->id, 'planned' => $line->id])
            ->fillForm(['status' => 'not_performed', 'non_execution_kind' => 'not_found', 'non_execution_reason' => null])
            ->call('save')->assertHasFormErrors(['non_execution_reason' => 'required'])
            ->assertSee('Informe o motivo da não realização ou interrupção.');

        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::WorkOrdersManage);
        $this->actingAs($foreign->user);
        $this->get(route('filament.app.resources.work-orders.view', ['tenant' => $foreign->tenant->slug, 'record' => $order->id, 'tab' => 'comparison']))->assertNotFound();
    }

    public function test_repeat_after_absence_consumes_the_balance_and_flags_excess_for_the_affected_occurrence(): void
    {
        $actor = $this->member->user;
        $line = $this->order->releasedRevision->items()->sole();
        $action = app(RecordExecutionItem::class);
        $snapshot = $this->order->releasedRevision->snapshot;
        $absent = $action->create($actor, $this->order, (string) Str::uuid(), ['planned_item_id' => $line->id, 'status' => 'not_performed', 'performed_on' => null, 'non_execution_kind' => 'not_found',
            'non_execution_reason' => 'Equipamento indisponível nesta visita.'] + $this->base);
        $progress = app(PlannedItemProgress::class)->calculate($line, $line->executionItems()->get());
        $this->assertSame(0, $progress['identified']);
        $this->assertSame('1.000', $progress['outstanding']);
        $second = $action->create($actor, $this->order, (string) Str::uuid(), ['asset_id' => $this->second->id] + $this->base);
        $this->assertSame($line->id, $second->planned_item_id);
        $this->assertCount(0, $second->discrepancies);
        $retry = ['repeated_from_item_id' => $absent->id, 'planned_item_id' => $line->id] + $this->base;
        try {
            $action->create($actor, $this->order, (string) Str::uuid(), $retry);
            $this->fail('A repeat that exceeds the forecast was accepted without recording the difference');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('difference_reason', $failure->errors());
        }
        $repeat = $action->create($actor, $this->order, (string) Str::uuid(), ['difference_reason' => 'Equipamento localizado posteriormente, acima da quantidade prevista.'] + $retry);
        $difference = $repeat->discrepancies()->sole();
        $this->assertSame('quantity_change', $difference->kind);
        $this->assertSame('1.000', $difference->expected_quantity);
        $this->assertSame('2.000', $difference->actual_quantity);
        $this->assertSame('not_found', $absent->discrepancies()->sole()->kind);
        $this->assertSame($snapshot, $this->order->releasedRevision->snapshot);
        $progress = app(PlannedItemProgress::class)->calculate($line, $line->executionItems()->get());
        $this->assertSame('2.000', $progress['executed']);
        $this->assertSame('1.000', $progress['excess']);
        $this->assertSame('0.000', $progress['outstanding']);
    }

    public function test_optional_equipment_can_be_identified_later_and_a_planned_type_still_requires_an_asset(): void
    {
        $actor = $this->member->user;
        $service = Service::findOrFail($this->base['service_id']);
        $service->update(['requires_asset' => false, 'requires_document' => false]);
        $record = app(RecordExecutionItem::class);
        $plan = ['service_id' => $service->id, 'quantity' => '1', 'planned_mode' => 'field'];
        $order = $this->releasedOrder([$plan]);
        $line = $order->releasedRevision->items()->sole();
        $this->assertNull($line->asset_type_id);
        $item = $record->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $line->id] + $this->base);
        $this->assertSame($this->first->id, $item->asset_id);
        $this->assertCount(0, $item->discrepancies);
        $this->assertSame('0.000', app(PlannedItemProgress::class)->calculate($line->fresh(), $line->executionItems()->get())['outstanding']);

        $typed = $this->releasedOrder([['asset_type_id' => $this->first->asset_type_id] + $plan]);
        try {
            $record->create($actor, $typed, (string) Str::uuid(), ['planned_item_id' => $typed->releasedRevision->items()->sole()->id, 'asset_id' => null] + $this->base);
            $this->fail('A planned instrument needs identification.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('asset_id', $error->errors());
        }
    }

    public function test_quantified_service_repeats_do_not_add_decimal_quantities(): void
    {
        $actor = $this->member->user;
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'field', 'requires_asset' => false]);
        $order = $this->releasedOrder([['service_id' => $service->id, 'quantity' => '2.500', 'planned_mode' => 'field']]);
        $line = $order->releasedRevision->items()->sole();
        $action = app(RecordExecutionItem::class);
        $input = ['service_id' => $service->id, 'asset_id' => null, 'quantity' => '1.250'] + $this->base;
        $first = $action->create($actor, $order, (string) Str::uuid(), $input);
        $repeat = $action->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $line->id, 'difference_reason' => 'Repetição solicitada pelo cliente', 'repeated_from_item_id' => $first->id, 'quantity' => '0.750'] + $input);
        $this->assertCount(0, $repeat->discrepancies);
        $second = $action->create($actor, $order, (string) Str::uuid(), $input);
        $this->assertSame($line->id, $second->planned_item_id);
        $this->assertCount(0, $second->discrepancies);
        $progress = app(PlannedItemProgress::class)->calculate($line, $line->executionItems()->get());
        $this->assertNull($progress['identified']);
        $this->assertSame('2.500', $progress['executed']);
        $this->assertSame('0.000', $progress['outstanding']);
        $largerRepeat = $action->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $line->id, 'repeated_from_item_id' => $repeat->id,
            'quantity' => '2.000', 'difference_reason' => 'Repetição com quantidade superior.'] + $input);
        $this->assertSame('quantity_change', $largerRepeat->discrepancies()->sole()->kind);
        $this->assertSame('3.250', $largerRepeat->discrepancies()->sole()->actual_quantity);
        $this->assertSame('0.750', app(PlannedItemProgress::class)->calculate($line, $line->executionItems()->get())['excess']);
    }

    public function test_altered_service_does_not_fulfil_the_original_planning_line(): void
    {
        $actor = $this->member->user;
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'field', 'requires_asset' => true]);
        $service->assetTypeLinks()->create(['asset_type_id' => $this->first->asset_type_id]);
        $order = $this->releasedOrder([['service_id' => $this->base['service_id'], 'asset_id' => $this->first->id, 'quantity' => '1', 'planned_mode' => 'field']]);
        $line = $order->releasedRevision->items()->sole();
        $action = app(RecordExecutionItem::class);
        $item = $action->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $line->id, 'service_id' => $service->id, 'difference_reason' => 'Serviço diferente do previsto.'] + $this->base);
        $this->assertSame('service_change', $item->discrepancies()->sole()->kind);
        $progress = app(PlannedItemProgress::class)->calculate($line, $line->executionItems()->get());
        $this->assertSame('0.000', $progress['executed']);
        $this->assertSame('1.000', $progress['outstanding']);
        $this->assertSame(1, $progress['occurrences']);

        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        Livewire::test(ViewWorkOrder::class, ['record' => $order->id])->set('tab', 'executions')
            ->assertSee('Registrar execução')->assertSee('Serviço alterado')->assertSee('Saldo em aberto');
    }

    public function test_excess_can_exceed_the_capacity_of_an_individual_quantity(): void
    {
        $actor = $this->member->user;
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'field', 'requires_asset' => false]);
        $order = $this->releasedOrder([['service_id' => $service->id, 'quantity' => '999999999.999', 'planned_mode' => 'field']]);
        $line = $order->releasedRevision->items()->sole();
        $action = app(RecordExecutionItem::class);
        $input = ['planned_item_id' => $line->id, 'service_id' => $service->id, 'asset_id' => null, 'quantity' => '999999999.999'] + $this->base;
        $action->create($actor, $order, (string) Str::uuid(), $input);
        $excess = $action->create($actor, $order, (string) Str::uuid(), ['difference_reason' => 'Quantidade adicional documentada.'] + $input);

        $this->assertSame('1999999999.998', $excess->discrepancies()->sole()->actual_quantity);
        $this->assertSame('999999999.999', app(PlannedItemProgress::class)->calculate($line, $line->executionItems()->get())['excess']);
    }

    private function releasedOrder(array $items): WorkOrder
    {
        $actor = $this->member->user;
        $order = WorkOrderFixture::accepted($actor, ['customer_id' => $this->order->customer_id, 'direct_reason' => 'Comparação fictícia',
            'scope' => 'Homologação de comparação', 'coordinator_membership_id' => $this->member->id, 'default_location_id' => $this->base['customer_location_id'], 'items' => $items]);

        return app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
    }

    public function test_authorized_substitution_destines_original_item_and_cannot_duplicate_coverage(): void
    {
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::WorkOrdersReconcile);
        $order = $this->releasedOrder([['service_id' => $this->base['service_id'], 'asset_id' => $this->first->id, 'quantity' => '1', 'planned_mode' => 'field']]);
        $revision = $order->releasedRevision;
        $line = $revision->items()->sole();
        $actual = app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $line->id, 'asset_id' => $this->second->id, 'difference_reason' => 'Substituição consentida'] + $this->base);
        $difference = $actual->discrepancies()->sole();
        $dispose = app(RecordFinalDisposition::class);
        $inspect = app(WorkOrderClosureReadiness::class);
        $data = ['disposition' => 'substituted', 'quantity' => '1', 'expected_remaining' => '1', 'discrepancy_id' => $difference->id, 'reason' => 'Cliente aceitou a substituição', 'authorized_by_name' => 'Cliente demo', 'occurred_at' => '2025-01-02 10:00:00', 'method' => 'email', 'reference' => 'SUB-DEMO'];
        try {
            $dispose->execute($actor, $order, $revision->id, 'planning', $line->id, $data);
            $this->fail('Substitution without reconciliation accepted');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('discrepancy_id', $failure->errors());
        }
        app(ReconcileDiscrepancy::class)->execute($actor, $order, $difference->id, 0, [
            'decision' => 'accept', 'impact' => 'technical', 'scope' => 'items', 'requires_revision' => false, 'requires_commercial_acceptance' => false, 'reason' => 'Aceite autorizado',
            'authorization_decision' => 'authorized', 'authorized_by_name' => 'Cliente demo', 'authorization_occurred_at' => '2025-01-02 10:00:00', 'authorization_method' => 'email', 'authorization_scope' => 'Substituição do equipamento', 'authorization_reference' => 'SUB-DEMO',
        ]);
        $dispose->execute($actor, $order, $revision->id, 'planning', $line->id, $data);
        $row = $inspect->inspect($order)['planning'][$line->id];
        $this->assertSame('0.000', $row['progress']['executed']);
        $this->assertSame('1.000', $row['disposed']);
        $this->assertSame('0.000', $row['remaining']);
        $event = $row['destinations']->sole();
        $this->assertSame($actual->id, $event->execution_item_id);
        try {
            $dispose->execute($actor, $order, $revision->id, 'planning', $line->id, $data);
            $this->fail('Substitution counted twice');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('quantity', $failure->errors());
        }
        $dispose->reverse($actor, $order, 'planning', $event->id, 'Reavaliar destinação');
        $this->assertSame('1.000', $inspect->inspect($order)['planning'][$line->id]['remaining']);
    }

    public function test_revised_order_preserves_occurrences_and_maps_coverage_across_versions(): void
    {
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::WorkOrdersRevise, PermissionKey::WorkOrdersReconcile);
        $this->activate($this->member);
        $order = $this->releasedOrder(array_map(fn ($asset) => ['service_id' => $this->base['service_id'], 'asset_id' => $asset->id, 'quantity' => '1', 'planned_mode' => 'field'], [$this->first, $this->second]));
        $base = $order->releasedRevision;
        [$lineA, $lineB] = $base->items;
        $assetData = ['customer_id' => $order->customer_id, 'asset_type_id' => $this->first->asset_type_id, 'status' => 'active'];
        $c = AssetFixture::existing($assetData + ['tag' => 'REV-C']);
        $d = AssetFixture::existing($assetData + ['tag' => 'REV-D']);
        $action = app(RecordExecutionItem::class);
        $a = $action->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $lineA->id] + $this->base);
        $b = $action->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $lineB->id, 'asset_id' => $this->second->id, 'status' => 'not_performed', 'performed_on' => null, 'non_execution_kind' => 'not_found', 'non_execution_reason' => 'B ausente'] + $this->base);
        $substitute = $action->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $lineB->id, 'asset_id' => $c->id, 'difference_reason' => 'Substituição de B por C'] + $this->base);
        $additional = $action->create($actor, $order, (string) Str::uuid(), ['asset_id' => $d->id, 'difference_reason' => 'Adicional D'] + $this->base);
        $snapshot = $base->snapshot;
        $facts = $order->executionItems()->orderBy('id')->get()->map(fn ($item) => $item->getRawOriginal())->all();
        $reconcile = app(ReconcileDiscrepancy::class);
        $assessment = ['decision' => 'assess', 'impact' => 'technical', 'scope' => 'items', 'requires_revision' => true, 'requires_commercial_acceptance' => false, 'reason' => 'Adequação do planejamento'];
        $authorization = ['authorization_decision' => 'authorized', 'authorized_by_name' => 'Responsável fictício', 'authorization_occurred_at' => '2025-01-02 10:00:00', 'authorization_method' => 'email', 'authorization_scope' => 'Alteração de escopo documentada', 'authorization_reference' => 'REV-DEMO'];
        $ids = [];
        foreach ([$b, $substitute, $additional] as $item) {
            $difference = $item->discrepancies()->sole();
            $ids[] = $difference->id;
            $reconcile->execute($actor, $order, $difference->id, 0, $assessment + ($item->id === $additional->id ? [] : $authorization));
        }
        $manage = app(ManageWorkOrderRevisions::class);
        $release = app(ReleaseWorkOrderRevision::class);
        $key = (string) Str::uuid();
        $revision = $manage->create($actor, $order, $key, 'Substituir B por C e incluir D', $ids);
        $this->assertSame(1, $revision->revision_no);
        $this->assertSame($revision->id, $manage->create($actor, $order, $key, 'Substituir B por C e incluir D', $ids)->id);
        $this->assertSame($base->id, $order->refresh()->current_released_revision_id);
        $this->assertSame('released', $base->refresh()->status);
        $this->assertSame($lineB->id, $revision->items[1]->previous_item_id);
        $this->assertSame($lineB->lineage_key, $revision->items[1]->lineage_key);
        $linked = $substitute->discrepancies()->sole();
        try {
            $reconcile->execute($actor, $order, $linked->id, $linked->latestEvent->id, ['decision' => 'accept', 'requires_revision' => false] + $assessment + $authorization);
            $this->fail('A draft revision released the discrepancy prematurely');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('requires_revision', $failure->errors());
        }
        $before = $revision->fingerprint();
        $input = $revision->planningData() + ['change_reason' => $revision->change_reason];
        $input['items'][1]['asset_id'] = $c->id;
        $input['items'][] = ['service_id' => $lineA->service_id, 'asset_id' => $d->id, 'quantity' => '1', 'planned_mode' => 'field'];
        $revision = $manage->save($actor, $order, $revision->id, $before, $input, $ids);
        $this->assertSame($base->id, $order->refresh()->current_released_revision_id);
        $diff = app(WorkOrderRevisionDiff::class)->compare($snapshot, $revision->preview_snapshot);
        $this->assertSame(['changed', 'added'], array_column($diff['items'], 'type'));
        $approval = ['authorized_by_name' => 'Cliente fictício', 'method' => 'email', 'reference' => 'REV-01', 'occurred_at' => '2025-01-04 10:00:00'];
        try {
            $release->execute($actor, $order, $revision->id, $before, $approval);
            $this->fail('Stale revision released');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('revision', $failure->errors());
        }
        $numberId = $order->document_number_id;
        $fingerprint = $revision->fingerprint();
        $failRelease = true;
        Event::listen('eloquent.updating: '.WorkOrderRevision::class, function ($model) use (&$failRelease, $revision) {
            if ($failRelease && $model->id === $revision->id && $model->status === 'released') {
                throw new \RuntimeException('Falha fictícia depois da substituição da revisão anterior.');
            }
        });
        try {
            $release->execute($actor, $order, $revision->id, $fingerprint, $approval);
            $this->fail('A failed revision release was committed');
        } catch (\RuntimeException $failure) {
            $this->assertStringContainsString('Falha fictícia', $failure->getMessage());
        } finally {
            $failRelease = false;
        }
        $this->assertSame('released', $base->refresh()->status);
        $this->assertSame('draft', $revision->refresh()->status);
        $this->assertSame($base->id, $order->refresh()->current_released_revision_id);
        $this->assertSame(0, $revision->executionLinks()->count());
        $this->assertSame(0, $revision->authorizations()->count());
        $revision = $release->execute($actor, $order, $revision->id, $fingerprint, $approval);
        $this->assertSame($revision->id, $release->execute($actor, $order, $revision->id, $fingerprint, $approval)->id);
        $this->assertSame($numberId, $order->refresh()->document_number_id);
        $this->assertSame('in_progress', $order->operational_status->value);
        $this->assertSame('superseded', $base->refresh()->status);
        $this->assertSame($snapshot, $base->snapshot);
        $this->assertSame($facts, $order->executionItems()->orderBy('id')->get()->map(fn ($item) => $item->getRawOriginal())->all());
        $this->assertSame('resolved', $b->discrepancies()->sole()->status);
        $this->assertSame($revision->id, $substitute->discrepancies()->sole()->currentResolution->reconciled_revision_id);
        $this->assertSame('in_review', $additional->discrepancies()->sole()->status);
        foreach ($revision->items as $line) {
            $this->assertSame('1.000', app(PlannedItemProgress::class)->calculate($line, $line->coveredExecutions())['executed']);
        }
        $this->assertSame(3, $revision->executionLinks()->count());
        $pending = $additional->discrepancies()->sole();
        $lateDecision = $reconcile->execute($actor, $order, $pending->id, $pending->latestEvent->id, ['decision' => 'accept', 'requires_revision' => false, 'requires_commercial_acceptance' => true, 'reason' => 'Documento de autorização prévia localizado após a liberação.'] + $assessment + $authorization);
        $this->assertSame('revised_order', $lateDecision->disposition);
        $this->assertSame($revision->id, $lateDecision->reconciled_revision_id);
        $repeat = $action->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $revision->items[1]->id, 'difference_reason' => 'Repetição solicitada pelo cliente', 'repeated_from_item_id' => $substitute->id, 'asset_id' => $c->id] + $this->base);
        $this->assertSame($revision->id, $repeat->reference_work_order_revision_id);
        $this->assertCount(0, $repeat->discrepancies);
        $this->assertSame('1.000', app(PlannedItemProgress::class)->calculate($revision->items[1], $revision->items[1]->fresh()->coveredExecutions())['executed']);
        $next = $manage->create($actor, $order, (string) Str::uuid(), 'Alteração futura');
        $this->assertSame(2, $next->revision_no);
        $abandoned = $manage->abandon($actor, $order, $next->id, $next->fingerprint(), 'Planejamento cancelado');
        $this->assertSame('abandoned', $abandoned->status);
        $this->assertDenied(fn () => $abandoned->update(['scope' => 'Mudança']));
        $this->assertSame(3, $manage->create($actor, $order, (string) Str::uuid(), 'Nova alteração')->revision_no);
        $this->assertSame(1, $order->revisions()->where('status', 'released')->count());
    }

    public function test_revision_comparison_quantities_removal_and_identifiers_without_divergences(): void
    {
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::WorkOrdersRevise);
        $this->activate($this->member);
        $base = $this->order->releasedRevision;
        $actual = app(RecordExecutionItem::class)->create($actor, $this->order, (string) Str::uuid(), $this->base);
        $manage = app(ManageWorkOrderRevisions::class);
        $release = app(ReleaseWorkOrderRevision::class);
        $draft = $manage->create($actor, $this->order, (string) Str::uuid(), 'Ampliar quantidade programada');
        $data = $draft->planningData() + ['change_reason' => $draft->change_reason];
        $data['scope'] = 'Escopo ampliado';
        $data['items'][0]['quantity'] = '3';
        $data['items'][] = ['service_id' => $this->base['service_id'], 'asset_id' => $this->second->id, 'quantity' => '1', 'planned_mode' => 'field'];
        $tampered = $data;
        $tampered['items'][0]['id'] = $base->items()->sole()->id;
        try {
            $manage->save($actor, $this->order, $draft->id, $draft->fingerprint(), $tampered, []);
            $this->fail('A historical line was accepted as a draft line');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('items.0.service_id', $failure->errors());
        }
        $draft = $manage->save($actor, $this->order, $draft->id, $draft->fingerprint(), $data, []);
        $comparison = app(WorkOrderRevisionDiff::class)->compare($base->snapshot, $draft->preview_snapshot);
        $this->assertContains(['field' => 'Quantidade', 'before' => '1', 'after' => '3'], $comparison['items'][0]['changes']);
        $this->assertSame('added', $comparison['items'][1]['type']);
        $this->assertContains('Escopo', array_column($comparison['general'], 'field'));
        $approval = ['authorized_by_name' => 'Cliente fictício', 'method' => 'email', 'reference' => 'REV-02', 'occurred_at' => '2025-01-04 10:00:00'];
        $released = $release->execute($actor, $this->order, $draft->id, $draft->fingerprint(), $approval);
        $this->assertSame($actual->id, $released->items[0]->coveredExecutions()->sole()->id);
        $this->assertSame('2.000', app(PlannedItemProgress::class)->calculate($released->items[0], $released->items[0]->coveredExecutions())['outstanding']);
        $next = $manage->create($actor, $this->order, (string) Str::uuid(), 'Retirar item não iniciado');
        $data = $next->planningData() + ['change_reason' => $next->change_reason];
        array_pop($data['items']);
        $next = $manage->save($actor, $this->order, $next->id, $next->fingerprint(), $data, []);
        $this->assertSame('removed', app(WorkOrderRevisionDiff::class)->compare($released->snapshot, $next->preview_snapshot)['items'][0]['type']);
        $next = $release->execute($actor, $this->order, $next->id, $next->fingerprint(), $approval);
        $this->assertSame(2, $next->revision_no);
        $this->assertSame(2, $released->items()->count());
        $this->assertSame('superseded', $released->refresh()->status);
        $this->assertSame($actual->id, $next->items()->sole()->coveredExecutions()->sole()->id);
        $this->assertSame($base->id, $actual->refresh()->reference_work_order_revision_id);
    }

    public function test_revision_permission_and_interface(): void
    {
        $actor = $this->member->user;
        $this->assertDenied(fn () => app(ManageWorkOrderRevisions::class)->create($actor, $this->order, (string) Str::uuid(), 'Mudança'));
        $this->roleFor($this->member, PermissionKey::WorkOrdersRevise, PermissionKey::WorkOrdersReconcile);
        $this->activate($this->member);
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $page = Livewire::test(ViewWorkOrder::class, ['record' => $this->order->id])->mountAction('createRevision')->fillForm(['reason' => 'Ajuste de escopo'])->callMountedAction()->assertHasNoActionErrors()->assertRedirect();
        $revision = $this->order->draftRevision()->sole();
        Livewire::test(WorkOrderRevisionPage::class, ['record' => $this->order->id, 'revision' => $revision->id])->assertSee('Rascunho')->fillForm(['scope' => 'Escopo revisado'])->call('save')->assertHasNoFormErrors()->assertSee('Escopo revisado')->assertSee('Comparação do planejamento');
        $revision->refresh();
        $this->assertSame('Escopo revisado', $revision->scope);
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::WorkOrdersRevise);
        $this->assertDenied(fn () => app(ManageWorkOrderRevisions::class)->create($foreign->user, $this->order, (string) Str::uuid(), 'Tentativa cruzada'));
    }

    public function test_reconciliation_preserves_independent_revision_requirements_authorizations_and_history(): void
    {
        Storage::fake('private');
        $actor = $this->member->user;
        $execution = app(RecordExecutionItem::class);
        $first = $execution->create($actor, $this->order, (string) Str::uuid(), $this->base);
        $second = $execution->create($actor, $this->order, (string) Str::uuid(), ['asset_id' => $this->second->id, 'difference_reason' => 'Instrumento adicional'] + $this->base);
        $difference = $second->discrepancies()->sole();
        $snapshot = $this->order->releasedRevision->snapshot;
        $assessment = ['decision' => 'assess', 'impact' => 'technical', 'scope' => 'items', 'reason' => 'Mudança técnica do planejamento.', 'requires_revision' => true, 'requires_commercial_acceptance' => false];
        $reconcile = app(ReconcileDiscrepancy::class);
        $this->assertDenied(fn () => $reconcile->execute($actor, $this->order, $difference->id, 0, $assessment));
        $this->roleFor($this->member, PermissionKey::WorkOrdersReconcile);
        $this->activate($this->member);
        $event = $reconcile->execute($actor, $this->order, $difference->id, 0, $assessment);
        $this->assertTrue($event->requires_revision);
        $this->assertFalse($event->requires_commercial_acceptance);
        $this->assertSame('in_review', $difference->refresh()->status);
        $this->assertSame('blocking', $difference->blocking_status);
        $this->assertSame([$second->id], $difference->affectedItems()->pluck('execution_item_id')->all());
        $this->assertSame($snapshot, $this->order->releasedRevision->snapshot);
        $this->assertDenied(fn () => $event->update(['reason' => 'Reescrever histórico']));
        $this->assertDenied(fn () => DiscrepancyEvent::query()->whereKey($event->id)->delete());
        $authorization = ['authorization_decision' => 'authorized', 'authorized_by_name' => 'Responsável fictício', 'authorization_occurred_at' => '2025-01-02 10:00:00', 'authorization_method' => 'email', 'authorization_scope' => 'Autorização expressa para o instrumento adicional', 'authorization_reference' => 'ACEITE-DEMO'];
        foreach ([
            [0, $assessment, 'decision'],
            [$event->id, ['decision' => 'accept', 'requires_revision' => false] + $assessment, 'authorization_decision'],
            [$event->id, ['decision' => 'accept', 'requires_revision' => false, 'authorization_decision' => 'refused'] + $assessment + $authorization, 'authorization_decision'],
            [$event->id, ['decision' => 'accept', 'requires_revision' => false, 'authorization_decision' => 'acknowledged'] + $assessment + $authorization, 'authorization_decision'],
            [$event->id, ['decision' => 'accept'] + $assessment + $authorization, 'decision'],
            [$event->id, ['decision' => 'accept', 'requires_revision' => false, 'authorization_occurred_at' => '2025-01-04 10:00:00'] + $assessment + $authorization, 'authorization_occurred_at'],
        ] as [$version, $input, $field]) {
            try {
                $reconcile->execute($actor, $this->order, $difference->id, $version, $input);
                $this->fail('Invalid decision accepted');
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey($field, $failure->errors());
            }
        }
        $this->assertCount(1, $difference->events);
        $otherOrder = $this->releasedOrder([['service_id' => $this->base['service_id'], 'asset_type_id' => $this->first->asset_type_id, 'quantity' => '1', 'planned_mode' => 'field']]);
        $otherItem = $execution->create($actor, $otherOrder, (string) Str::uuid(), $this->base);
        try {
            $reconcile->execute($actor, $this->order, $difference->id, $event->id, ['affected_item_ids' => [$otherItem->id]] + $assessment);
            $this->fail('Cross-order item accepted');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('affected_item_ids', $failure->errors());
        }
        $accepted = $reconcile->execute($actor, $this->order, $difference->id, $event->id, ['decision' => 'accept', 'impact' => 'commercial', 'requires_revision' => false, 'requires_commercial_acceptance' => true, 'affected_item_ids' => [$first->id]] + $assessment + $authorization, UploadedFile::fake()->image('aceite.png'));
        $this->assertSame('resolved', $difference->refresh()->status);
        $this->assertSame('non_blocking', $difference->blocking_status);
        $this->assertSame($accepted->id, $difference->current_resolution_id);
        $this->assertFalse($accepted->requires_revision);
        $this->assertTrue($accepted->requires_commercial_acceptance);
        $this->assertSame('authorized', $accepted->authorization->decision);
        $this->assertSame('Data anterior à data do serviço', $accepted->authorizationTiming($this->member->tenant->timezone));
        $this->assertSame($accepted->evidence_file_id, $accepted->authorization->evidence_file_id);
        [$file, $bytes] = app(PrivateFiles::class)->read($actor, $accepted->evidence->identifier);
        $this->assertSame($file->sha256, hash('sha256', $bytes));
        $reopened = $reconcile->execute($actor, $this->order, $difference->id, $accepted->id, ['decision' => 'reopen', 'reason' => 'Nova informação relevante.']);
        $this->assertTrue($reopened->requires_commercial_acceptance);
        $this->assertSame('blocking', $difference->refresh()->blocking_status);
        $this->assertNull($difference->current_resolution_id);
        $this->assertCount(2, $reopened->affected_items_snapshot);
        $this->assertSame($snapshot, $this->order->releasedRevision->snapshot);
        $this->assertNull($second->refresh()->planned_item_id);
        $reused = $reconcile->execute($actor, $this->order, $difference->id, $reopened->id, ['decision' => 'accept', 'impact' => 'commercial', 'requires_revision' => false, 'requires_commercial_acceptance' => true, 'affected_item_ids' => [$first->id], 'authorization_decision' => 'reuse'] + $assessment);
        $this->assertSame($accepted->authorization_id, $reused->authorization_id);
        $this->assertSame(4, $difference->events()->count());
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::WorkOrdersReconcile);
        $this->assertDenied(fn () => $reconcile->execute($foreign->user, $this->order, $difference->id, $reopened->id, $assessment));
        $this->assertDenied(fn () => app(PrivateFiles::class)->read($foreign->user, $file->identifier));
    }

    public function test_reconciliation_interface_records_assessment_and_not_publish(): void
    {
        $actor = $this->member->user;
        $execution = app(RecordExecutionItem::class);
        $execution->create($actor, $this->order, (string) Str::uuid(), $this->base);
        $item = $execution->create($actor, $this->order, (string) Str::uuid(), ['asset_id' => $this->second->id, 'difference_reason' => 'Instrumento adicional'] + $this->base);
        $difference = $item->discrepancies()->sole();
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        Livewire::test(ViewWorkOrder::class, ['record' => $this->order->id])->set('tab', 'comparison')->assertDontSee('Avaliar divergência');
        $this->roleFor($this->member, PermissionKey::WorkOrdersReconcile);
        $this->activate($this->member);
        $page = Livewire::test(ViewWorkOrder::class, ['record' => $this->order->id])->set('tab', 'comparison')->assertSee('Avaliar divergência');
        $page->mountAction('reconcileDiscrepancy', arguments: ['difference' => $difference->id, 'event' => 0])->assertActionMounted('reconcileDiscrepancy')
            ->fillForm(['decision' => 'not_publish', 'impact' => 'technical', 'scope' => 'items', 'requires_revision' => 0, 'requires_commercial_acceptance' => 0, 'reason' => 'Documento não aprovado para entrega.'])
            ->callMountedAction()->assertHasNoActionErrors()->assertSee('Não publicar');
        $this->assertSame('resolved', $difference->refresh()->status);
        $this->assertSame('blocking', $difference->blocking_status);
        $this->assertSame('not_publish', $difference->currentResolution->disposition);
        $page->mountAction('discrepancyHistory', arguments: ['difference' => $difference->id])->assertActionMounted('discrepancyHistory')->assertSee('Documento não aprovado para entrega.');
    }

    public function test_commercial_addition_keeps_a_pending_case_and_delivers_once_per_eligible_recipient(): void
    {
        $actor = $this->member->user;
        $action = app(RecordExecutionItem::class);
        $action->create($actor, $this->order, (string) Str::uuid(), $this->base);
        $extra = $action->create($actor, $this->order, (string) Str::uuid(), ['additional' => true, 'asset_id' => $this->second->id, 'difference_reason' => 'Excedente fictício'] + $this->base);
        $difference = $extra->discrepancies()->sole();
        $this->assertFalse($difference->blocksPublication());
        $readiness = app(WorkOrderClosureReadiness::class);
        $this->assertFalse($readiness->publicationBlocked($extra));
        $notices = app(CommercialNotices::class);
        $notices->deliver($difference->id);
        $this->assertDatabaseMissing('execution_notices', ['membership_id' => $this->member->id, 'discrepancy_id' => $difference->id]);
        $commercial = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($commercial, PermissionKey::WorkOrdersReconcile);
        $this->activate($commercial);
        $notices->deliver($difference->id);
        $this->assertTrue($notices->inbox($this->order->id)->sole()->unread);
        $notices->read($difference->id);
        $notices->deliver($difference->id);
        $this->assertFalse($notices->inbox($this->order->id)->sole()->unread);
        $this->assertSame('pending', $difference->refresh()->status);
        app(ReconcileDiscrepancy::class)->execute($commercial->user, $this->order, $difference->id, 0, ['decision' => 'assess', 'impact' => 'technical', 'scope' => 'items', 'requires_revision' => false, 'requires_commercial_acceptance' => false, 'reason' => 'Impedimento técnico identificado']);
        $this->assertTrue($readiness->publicationBlocked($extra));
    }

    public function test_additional_requires_reason_and_attachment_is_private(): void
    {
        $action = app(RecordExecutionItem::class);
        $first = $action->create($this->member->user, $this->order, (string) Str::uuid(), $this->base);
        try {
            $action->create($this->member->user, $this->order, (string) Str::uuid(), ['asset_id' => $this->second->id] + $this->base);
            $this->fail('Additional without reason accepted');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('difference_reason', $failure->errors());
        }
        Storage::fake('private');
        $file = app(PrivateFiles::class)->uploadExecution($this->member->user, $first, UploadedFile::fake()->image('photo.png'));
        $this->assertSame($first->customer_id, $file->customer_id);
        $this->assertSame($file->id, $first->attachments()->sole()->stored_file_id);
        $this->assertSame($file->id, app(PrivateFiles::class)->read($this->member->user, $file->identifier)[0]->id);
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::ExecutionsRecord);
        $this->assertDenied(fn () => $action->create($other->user, $this->order, (string) Str::uuid(), $this->base));
        $this->assertDenied(fn () => app(PrivateFiles::class)->uploadExecution($other->user, $first, UploadedFile::fake()->image('photo.png')));
    }

    public function test_specific_asset_absence_substitution_and_additional_preserve_plan(): void
    {
        $actor = $this->member->user;
        $assetData = ['customer_id' => $this->order->customer_id, 'asset_type_id' => $this->first->asset_type_id, 'status' => 'active'];
        $replacement = AssetFixture::existing($assetData + ['tag' => 'MAN-C']);
        $additional = AssetFixture::existing($assetData + ['tag' => 'MAN-D']);
        $plan = $this->order->planningData();
        $plan['items'] = [
            ['service_id' => $this->base['service_id'], 'asset_id' => $this->first->id, 'quantity' => '1', 'planned_mode' => 'field'],
            ['service_id' => $this->base['service_id'], 'asset_id' => $this->second->id, 'quantity' => '1', 'planned_mode' => 'field'],
        ];
        $order = WorkOrderFixture::accepted($actor, $plan);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $revision = $order->releasedRevision;
        $snapshot = $revision->snapshot;
        [$plannedA, $plannedB] = $revision->items()->pluck('id')->all();
        $action = app(RecordExecutionItem::class);
        $first = $action->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $plannedA] + $this->base);
        $absent = $action->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $plannedB, 'asset_id' => $this->second->id, 'status' => 'not_performed', 'performed_on' => null, 'non_execution_reason' => 'Não localizado'] + $this->base);
        $substitute = $action->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $plannedB, 'asset_id' => $replacement->id, 'difference_reason' => 'Substituição no local'] + $this->base);
        $extra = $action->create($actor, $order, (string) Str::uuid(), ['asset_id' => $additional->id, 'difference_reason' => 'Equipamento adicional'] + $this->base);
        $this->assertSame('not_performed', $absent->discrepancies()->sole()->kind);
        $this->assertSame('substitution', $substitute->discrepancies()->sole()->kind);
        $this->assertSame('additional', $extra->discrepancies()->sole()->kind);
        $this->assertSame($snapshot, $order->releasedRevision->snapshot);
        $this->assertSame(4, $order->executionItems()->count());
        $repeat = $action->create($actor, $order, (string) Str::uuid(), ['difference_reason' => 'Repetição solicitada pelo cliente', 'repeated_from_item_id' => $first->id, 'planned_item_id' => $plannedA] + $this->base);
        $this->assertSame($first->id, $repeat->repeated_from_item_id);
    }

    public function test_worksheet_remains_private_and_retries_are_idempotent(): void
    {
        $actor = $this->member->user;
        $item = app(RecordExecutionItem::class)->create($actor, $this->order, (string) Str::uuid(), $this->base);
        Storage::fake('private');
        $path = tempnam(sys_get_temp_dir(), 'send-exec-sheet-');
        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path, \ZipArchive::OVERWRITE));
            $zip->addFromString('[Content_Types].xml', '<Types><Override ContentType="application/vnd.ms-excel.sheet.macroEnabled.main+xml"/></Types>');
            $zip->addFromString('xl/workbook.xml', '<workbook/>');
            $zip->close();
            $upload = new UploadedFile($path, 'registro.xlsm', 'application/zip', null, true);
            $files = app(PrivateFiles::class);
            $file = $files->uploadExecution($actor, $item, $upload);
            $this->assertSame('application/vnd.ms-excel.sheet.macroEnabled.12', $file->mime_type);
            $this->assertSame($file->id, $files->uploadExecution($actor, $item, $upload)->id);
            $this->assertSame(1, $item->attachments()->count());
            $this->assertSame(file_get_contents($path), $files->read($actor, $file->identifier)[1]);
        } finally {
            unlink($path);
        }
    }

    public function test_execution_is_recorded_from_order_interface(): void
    {
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $planned = $this->order->releasedRevision->items()->sole()->id;
        Livewire::test(ViewWorkOrder::class, ['record' => $this->order->id])->set('tab', 'executions')->assertSee('Itens planejados')->assertSee('Registrar execução')->assertDontSee('Registrar atendimento');
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $this->order->id, 'planned' => $planned])->assertDontSee('Atendimento existente')->assertSee('Técnico responsável')->fillForm($this->base)->call('save')->assertHasNoFormErrors()->assertRedirect();
        $item = ServiceExecutionItem::sole();
        $this->assertSame(ExecutionItemStatus::Performed, $item->status);
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $this->order->id, 'item' => $item->id])->assertSee('MAN-A')->assertSee('Registro técnico');
        Livewire::test(ViewWorkOrder::class, ['record' => $this->order->id])->set('tab', 'executions')->assertSee('MAN-A')->assertSee('Executado');
    }

    public function test_additional_equipment_can_be_registered_without_leaving_execution(): void
    {
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $case = WorkOrderFixture::attachCase($this->order);
        $page = Livewire::test(ServiceExecutionItemPage::class, ['record' => $this->order->id])
            ->fillForm(['service_id' => $this->base['service_id'], 'mode' => 'field'])
            ->callAction(TestAction::make('registerAsset')->schemaComponent('asset_id'), ['asset_type_id' => $this->first->asset_type_id, 'tag' => 'NOVO-1'])
            ->assertHasNoActionErrors();
        $asset = Asset::query()->where('tag', 'NOVO-1')->sole();
        $this->assertDatabaseHas('service_case_assets', ['service_case_id' => $case->id, 'asset_id' => $asset->id]);
        $this->assertSame($this->order->customer_id, $asset->customer_id);
        $page->callAction(TestAction::make('registerLocation')->schemaComponent('customer_location_id'), ['type_name' => 'Base', 'name' => 'Unidade de campo'])
            ->assertHasNoActionErrors();
        $location = $this->order->customer->locations()->where('name', 'Unidade de campo')->sole();
        $page->assertFormSet(['asset_id' => $asset->id, 'customer_location_id' => $location->id])
            ->fillForm(['status' => 'performed', 'performed_on' => '2025-01-03'])
            ->call('save')->assertHasFormErrors(['difference_reason'])
            ->assertFormSet(['asset_id' => $asset->id, 'customer_location_id' => $location->id])
            ->fillForm(['difference_reason' => 'Cliente solicitou atendimento na nova unidade.'])
            ->call('save')->assertHasNoFormErrors()->assertRedirect();
        $this->assertSame($asset->id, $this->order->executionItems()->sole()->asset_id);
    }

    public function test_next_intervention_uses_calendar_periods_without_overflow(): void
    {
        foreach ([
            ['2024-02-29', 1, 'years', '2025-02-28'],
            ['2026-08-31', 6, 'months', '2027-02-28'],
            ['2024-01-31', 1, 'months', '2024-02-29'],
            ['2024-02-28', 2, 'days', '2024-03-01'],
        ] as [$performed, $count, $unit, $expected]) {
            $service = ['recurrence_value' => $count, 'recurrence_unit' => $unit, 'recurrence_source' => 'procedure'];
            $this->assertSame($expected, NextIntervention::suggest($service, $performed)['next_due_date']);
        }
        $this->assertSame([], NextIntervention::suggest([], '2025-01-01'));
        $this->assertSame([], NextIntervention::suggest($service, '2025-02-29'));
        $this->assertSame([], NextIntervention::suggest($service, '9999-12-31'));
    }

    public function test_next_intervention_freezes_the_period_and_confirms_only_the_current_technical_version(): void
    {
        $actor = $this->member->user;
        $service = Service::findOrFail($this->base['service_id']);
        $service->update(['requires_document' => false, 'recurrence_value' => 6, 'recurrence_unit' => 'months', 'recurrence_source' => 'procedure']);
        $action = app(RecordExecutionItem::class);
        $query = app(CurrentDueDateQuery::class);
        $key = (string) Str::uuid();
        $item = $action->create($actor, $this->order, $key, ['status' => 'pending', 'performed_on' => null, 'technical' => []] + $this->base);
        $this->assertNull($item->currentTechnicalRecord);
        $this->assertSame(0, $item->dueRecords()->count());
        $service->update(['requires_document' => true, 'recurrence_value' => 12]);
        $input = ['performed_on' => '2025-08-31'] + $this->base;
        $item = $action->update($actor, $item, $action->fingerprint($item), $input);
        $this->assertSame(6, $item->service_snapshot['recurrence_value']);
        $first = $item->confirmedDueRecord();
        $this->assertNull($first->certificate_revision_id);
        $this->assertSame($item->current_technical_record_id, $first->technicalRecord->id);
        $this->assertSame($this->member->id, $first->confirmed_by_membership_id);
        $this->assertSame('2026-02-28', $first->next_due_date->toDateString());
        $this->assertSame('Confirmado na execução', $query->forAsset($actor, $this->first)->sole()['status']);
        $this->assertSame($item->id, $action->create($actor, $this->order, $key, $input)->id);
        $this->assertSame(1, $item->dueRecords()->count());

        $manual = ['next_due_date' => '2026-03-06', 'source' => 'customer'];
        try {
            $action->update($actor, $item, $action->fingerprint($item), ['next_intervention' => $manual, 'change_reason' => 'Ajuste'] + $input);
            $this->fail('O prazo diferente do catálogo exige justificativa.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('next_intervention.notes', $failure->errors());
        }
        $manual['notes'] = 'Data solicitada pelo cliente';
        $item = $action->update($actor, $item, $action->fingerprint($item), ['next_intervention' => $manual, 'change_reason' => 'Ajuste'] + $input);
        $this->assertSame('2026-03-06', $item->confirmedDueRecord()->next_due_date->toDateString());
        $this->assertSame('2026-02-28', $first->refresh()->next_due_date->toDateString());
        $this->assertSame([$item->asset_id], $query->matchingAssets($actor, Asset::query(), ['due_from' => '2026-03-06', 'due_to' => '2026-03-06']));
        $item = $action->update($actor, $item, $action->fingerprint($item), ['next_intervention' => [], 'change_reason' => 'Retirado'] + $input);
        $item = $action->update($actor, $item, $action->fingerprint($item), $input);
        $this->assertNull($item->confirmedDueRecord());
        $this->assertSame(2, $item->dueRecords()->count());
        $this->assertSame('undefined', $query->forAsset($actor, $this->first)->sole()['date_state']);
        $this->assertFalse($query->forAsset($actor, $this->first)->sole()['confirmed']);

        $another = $action->create($actor, $this->order, (string) Str::uuid(), [
            'asset_id' => $this->second->id, 'difference_reason' => 'Outro instrumento',
        ] + $input);
        $this->assertSame('2026-08-31', $another->currentTechnicalRecord->data['next_intervention']['next_due_date']);
        $this->assertNull($another->confirmedDueRecord());
        $this->assertFalse($query->forAsset($actor, $this->second)->sole()['confirmed']);

        $row = $first->getRawOriginal();
        unset($row['id']);
        foreach ([
            ['technical_record_id' => null, 'certificate_revision_id' => null],
            ['technical_record_id' => $another->current_technical_record_id],
            ['technical_record_id' => $first->technical_record_id],
        ] as $invalid) {
            try {
                DB::table('service_due_records')->insert($invalid + $row);
                $this->fail('MySQL aceitou uma origem ausente, trocada ou duplicada.');
            } catch (QueryException $failure) {
                $this->assertMatchesRegularExpression('/due_(one_origin|technical_fk|technical_uq)/', $failure->getMessage());
            }
        }
    }

    public function test_next_intervention_recalculates_the_original_period_only_for_an_authorized_correction(): void
    {
        $actor = $this->member->user;
        $service = Service::findOrFail($this->base['service_id']);
        $service->update(['requires_document' => false, 'recurrence_value' => 90, 'recurrence_unit' => 'days', 'recurrence_source' => 'technical']);
        $input = $this->base;
        unset($input['technical']);
        $action = app(RecordExecutionItem::class);
        $item = $action->create($actor, $this->order, (string) Str::uuid(), $input);
        $this->assertSame('2025-04-03', $item->confirmedDueRecord()->next_due_date->toDateString());
        $service->update(['recurrence_value' => 30]);
        $correction = ['performed_on' => '2025-01-12', 'change_reason' => 'Correção da data de realização'] + $input;
        $other = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::ExecutionsRecord);
        $this->assertDenied(fn () => $action->update($other->user, $item, $action->fingerprint($item), $correction));
        $this->activate($this->member);
        $item = $action->update($actor, $item, $action->fingerprint($item), $correction);
        $this->assertSame('2025-04-12', $item->confirmedDueRecord()->next_due_date->toDateString());
        $this->assertSame(2, $item->dueRecords()->count());
        $this->assertSame(2, $item->technicalRecords()->count());
    }

    public function test_next_intervention_manual_without_a_period_confirms_on_performance_but_never_without_equipment(): void
    {
        $actor = $this->member->user;
        $service = Service::findOrFail($this->base['service_id']);
        $service->update(['requires_document' => false]);
        $action = app(RecordExecutionItem::class);
        $manual = ['next_due_date' => '2026-02-03', 'source' => 'customer'];
        $item = $action->create($actor, $this->order, (string) Str::uuid(), ['next_intervention' => $manual] + $this->base);
        $this->assertSame($manual, $item->confirmedDueRecord()->definition());
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        Livewire::test(ViewAsset::class, ['record' => $this->first->id])->assertSee('Confirmado na execução')->assertSee('03/02/2026');
        $service->update(['requires_asset' => false, 'recurrence_value' => 90, 'recurrence_unit' => 'days', 'recurrence_source' => 'procedure']);
        $optional = $this->releasedOrder([['service_id' => $service->id, 'quantity' => '1', 'planned_mode' => 'field']]);
        $other = $action->create($actor, $optional, (string) Str::uuid(), ['asset_id' => null] + $this->base);
        $this->assertArrayNotHasKey('next_intervention', $other->currentTechnicalRecord->data);
        $this->assertNull($other->confirmedDueRecord());
    }

    public function test_next_intervention_preserves_versions_and_orders_by_real_service_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-18 12:00:00', $this->member->tenant->timezone));
        $actor = $this->member->user;
        $action = app(RecordExecutionItem::class);
        $query = app(CurrentDueDateQuery::class);
        $due = ['next_due_date' => '2026-11-01', 'source' => 'customer'];
        $item = $action->create($actor, $this->order, (string) Str::uuid(), ['performed_on' => '2026-01-03', 'next_intervention' => $due] + $this->base);
        $this->assertSame('overdue', $query->forAsset($actor, $this->first)->sole()['date_state']);
        $original = $item->currentTechnicalRecord;
        $item = $action->update($actor, $item, $action->fingerprint($item), ['performed_on' => '2026-01-03', 'next_intervention' => ['next_due_date' => '2026-12-18', 'source' => 'technical'], 'change_reason' => 'Nova definição documentada'] + $this->base);
        $this->assertSame('2026-11-01', $original->refresh()->data['next_intervention']['next_due_date']);
        $this->assertSame('due_today', $query->forAsset($actor, $this->first)->sole()['date_state']);
        $this->assertSame('10,00 bar', $item->currentTechnicalRecord->data['results']);
        $older = $action->create($actor, $this->order, (string) Str::uuid(), [
            'difference_reason' => 'Repetição solicitada pelo cliente', 'repeated_from_item_id' => $item->id, 'planned_item_id' => $item->planned_item_id,
            'performed_on' => '2025-01-02', 'next_intervention' => ['next_due_date' => '2027-02-01', 'source' => 'procedure'],
        ] + $this->base);
        $this->assertNotSame($item->id, $older->id);
        $this->assertSame($item->id, $query->forAsset($actor, $this->first)->sole()['item']->id);
        $otherService = Service::factory()->create(['active' => true, 'execution_modes' => 'field', 'requires_asset' => true]);
        $otherService->assetTypeLinks()->create(['asset_type_id' => $this->first->asset_type_id]);
        $action->create($actor, $this->order, (string) Str::uuid(), ['service_id' => $otherService->id, 'difference_reason' => 'Serviço adicional', 'next_intervention' => ['next_due_date' => '2027-05-03', 'source' => 'customer']] + $this->base);
        $this->assertEqualsCanonicalizing(['due_today', 'upcoming'], $query->forAsset($actor, $this->first)->pluck('date_state')->all());
        $this->travelTo(CarbonImmutable::parse('2026-12-19 12:00:00', $this->member->tenant->timezone));
        $this->assertEqualsCanonicalizing(['overdue', 'upcoming'], $query->forAsset($actor, $this->first)->pluck('date_state')->all());
        $this->travelTo(CarbonImmutable::parse('2026-12-18 12:00:00', $this->member->tenant->timezone));

        $this->assertSame([$this->first->id], $query->matchingAssets($actor, Asset::query(), ['due_state' => 'due_today']));
        $this->assertSame([$this->first->id], $query->matchingAssets($actor, Asset::query(), ['due_from' => '2027-05-01', 'due_to' => '2027-05-05']));
        $this->assertSame([], $query->matchingAssets($actor, Asset::query(), ['due_from' => '2027-02-01', 'due_to' => '2027-02-01']));

        $newer = $action->create($actor, $this->order, (string) Str::uuid(), [
            'difference_reason' => 'Repetição solicitada pelo cliente', 'repeated_from_item_id' => $older->id, 'planned_item_id' => $item->planned_item_id, 'performed_on' => '2026-12-01',
        ] + $this->base);
        $this->assertSame('undefined', $query->forAsset($actor, $this->first)->firstWhere('item.id', $newer->id)['date_state']);
        $action->create($actor, $this->order, (string) Str::uuid(), [
            'difference_reason' => 'Repetição solicitada pelo cliente', 'repeated_from_item_id' => $newer->id, 'planned_item_id' => $newer->planned_item_id, 'performed_on' => '2026-12-01', 'next_intervention' => ['next_due_date' => '2027-01-01', 'source' => 'customer'],
        ] + $this->base);
        $ambiguous = $query->forAsset($actor, $this->first)->firstWhere('status', 'Ocorrências com data ambígua');
        $this->assertNotNull($ambiguous);
        $this->assertNull($ambiguous['item']);
        $this->assertSame([], $ambiguous['definition']);
    }

    public function test_next_intervention_validation_and_access(): void
    {
        $actor = $this->member->user;
        $action = app(RecordExecutionItem::class);
        $query = app(CurrentDueDateQuery::class);
        $item = $action->create($actor, $this->order, (string) Str::uuid(), $this->base);
        $invalid = [
            [['next_due_date' => '2026-01-03'], 'next_intervention.source'],
            [['next_due_date' => '2024-01-03', 'source' => 'customer'], 'next_intervention.next_due_date'],
            [['next_due_date' => '2026-02-03', 'source' => 'procedure', 'recurrence_value' => 1, 'recurrence_unit' => 'years'], 'next_intervention.notes'],
            [['recurrence_value' => 2, 'source' => 'technical'], 'next_intervention.recurrence_unit'],
        ];
        foreach ($invalid as [$due, $field]) {
            try {
                $action->update($actor, $item, $action->fingerprint($item), ['next_intervention' => $due, 'change_reason' => 'Teste'] + $this->base);
                $this->fail('Invalid deadline accepted');
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey($field, $failure->errors());
            }
        }
        $this->assertSame(1, $item->technicalRecords()->count());
        $item = $action->update($actor, $item, $action->fingerprint($item), ['next_intervention' => ['next_due_date' => '2026-02-03', 'source' => 'procedure', 'recurrence_value' => 1, 'recurrence_unit' => 'years', 'notes' => 'Prazo diferente combinado'], 'change_reason' => 'Definição'] + $this->base);
        $this->assertSame(2, $item->technicalRecords()->count());
        $item = $action->update($actor, $item, $action->fingerprint($item), ['next_intervention' => [], 'change_reason' => 'Prazo retirado'] + $this->base);
        $this->assertArrayNotHasKey('next_intervention', $item->currentTechnicalRecord->data);
        $this->assertCount(3, $item->technicalRecords);
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::AssetsManage, PermissionKey::ExecutionsRecord);
        $this->assertDenied(fn () => $query->forAsset($other->user, $this->first));
        $this->assertDenied(fn () => $action->update($other->user, $item, $action->fingerprint($item), $this->base));
    }

    public function test_representative_equipment_lists_and_due_filter_benchmark(): void
    {
        $actor = $this->member->user;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $action = app(RecordExecutionItem::class);
        $item = $action->create($actor, $this->order, (string) Str::uuid(), ['next_intervention' => ['next_due_date' => '2027-02-03', 'source' => 'customer']] + $this->base);
        $asset = $this->first->getAttributes();
        unset($asset['id']);
        $rows = [];
        for ($i = 1; $i <= 1200; $i++) {
            $rows[] = array_replace($asset, ['internal_code' => 'PERF-'.str_pad((string) $i, 5, '0', STR_PAD_LEFT), 'tag' => 'PERF-'.$i, 'name' => 'Instrumento fictício '.$i]);
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('assets')->insert($chunk);
        }
        $ids = Asset::query()->where('internal_code', 'like', 'PERF-%')->orderBy('id')->limit(600)->pluck('id');
        $occurrence = $item->getAttributes();
        unset($occurrence['id']);
        $rows = [];
        foreach ($ids as $id) {
            $snapshot = json_decode($occurrence['asset_snapshot'], true, flags: JSON_THROW_ON_ERROR);
            $snapshot['id'] = $id;
            $rows[] = array_replace($occurrence, ['asset_id' => $id, 'asset_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'current_technical_record_id' => null, 'planned_item_id' => null, 'registration_key' => (string) Str::uuid()]);
        }
        foreach (array_chunk($rows, 150) as $chunk) {
            DB::table('service_execution_items')->insert($chunk);
        }
        $measurements = [];
        $measure = function (string $label, callable $callback) use (&$measurements) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $start = hrtime(true);
            try {
                $result = $callback();
                $queries = DB::getQueryLog();
                $elapsed = (hrtime(true) - $start) / 1e6;
                $measurements[$label][] = ['ms' => $elapsed, 'queries' => count($queries)];
                $patterns = collect($queries)->countBy('query')->sortDesc()->take(5)->values()->all();
                fwrite(STDOUT, sprintf("\n%s: %.1f ms; %d SQL; %.1f ms SQL; repetições %s\n", $label, $elapsed, count($queries), array_sum(array_column($queries, 'time')), json_encode($patterns)));

                return $result;
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        };
        $this->assertSame(1202, Asset::query()->count());
        $list = $measure('ATV-01 25 linhas, 1202 equipamentos', fn () => Livewire::test(ListAssets::class));
        $measure('ATV-01 50 linhas, 1202 equipamentos', fn () => $list->set('tableRecordsPerPage', 50));
        $matches = $measure('Filtro de prazo, 1202 equipamentos/601 ocorrências', fn () => app(CurrentDueDateQuery::class)->matchingAssets($actor, Asset::query(), ['due_state' => 'undefined']));
        $this->assertCount(600, $matches);
        $measure('ATV-01 filtro 50 linhas', fn () => $list->filterTable('interventions', ['due_state' => 'undefined']));
        $this->assertSame(50, $list->instance()->getTableRecords()->count());
        $list->filterTable('interventions', ['due_state' => null]);
        for ($i = 0; $i < 10; $i++) {
            $measure('ATV-01 paginação 25/50', fn () => $list->set('tableRecordsPerPage', $i % 2 === 0 ? 25 : 50));
        }
        for ($i = 0; $i < 5; $i++) {
            $list->filterTable('interventions', ['due_state' => null]);
            $measure('ATV-01 filtro repetido 50 linhas', fn () => $list->filterTable('interventions', ['due_state' => 'undefined']));
        }
        $this->roleFor($this->member, PermissionKey::AuditView);
        $audit = (array) DB::table('activity_logs')->where('tenant_id', $this->member->tenant_id)->first();
        unset($audit['id']);
        $audit['action'] = 'performance.synthetic';
        $audit['before_data'] = null;
        $audit['after_data'] = null;
        $audit['context'] = null;
        for ($i = 0; $i < 6; $i++) {
            DB::table('activity_logs')->insert(array_fill(0, 250, $audit));
        }
        $auditList = Livewire::test(AuditHistory::class);
        for ($i = 0; $i < 5; $i++) {
            $measure('AUD-01 paginação 25/50, 1500 eventos', fn () => $auditList->set('tableRecordsPerPage', $i % 2 === 0 ? 25 : 50));
        }
        $tenant = $this->member->tenant;
        $tenant->update(['slug' => 'empresa-perf-'.Str::lower(Str::random(8))]);
        $this->activate($this->member);
        $customer = $this->first->customer;
        $email = 'perf-'.Str::random(8).'@example.test';
        $password = 'Demo-Portal-Perf-2026!';
        $invite = parse_url(app(ManageCustomerPortal::class)->issue($actor, $customer, $customer->contacts()->create(['name' => 'Portal fictício', 'email' => $email])), PHP_URL_FRAGMENT);
        app(ClaimCustomerPortalInvite::class)->execute($tenant, $invite, $email, $password);
        $this->post(route('portal.authenticate', ['tenant' => $tenant->slug]), ['email' => $email, 'password' => $password])->assertRedirect();
        for ($i = 0; $i < 5; $i++) {
            $measure('Portal de certificados com 1202 equipamentos cadastrados', fn () => $this->get(route('portal.certificates', ['tenant' => $tenant->slug, 'page' => $i + 1]))->assertOk());
        }
        foreach (['ATV-01 paginação 25/50' => 25, 'ATV-01 filtro repetido 50 linhas' => 100, 'AUD-01 paginação 25/50, 1500 eventos' => 25, 'Portal de certificados com 1202 equipamentos cadastrados' => 30] as $label => $maximum) {
            $samples = collect($measurements[$label]);
            $times = $samples->pluck('ms')->sort()->values();
            fwrite(STDOUT, sprintf("\n%s p95: %.1f ms, máximo %d SQL\n", $label, $times[(int) ceil($times->count() * .95) - 1], $samples->max('queries')));
            $this->assertLessThanOrEqual($maximum, $samples->max('queries'));
        }

    }

    public function test_overview_links_to_authorized_operational_queue(): void
    {
        $actor = $this->member->user;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $page = Livewire::test(Overview::class)
            ->assertSee('Resumo da operação')
            ->assertDontSee('Com divergências pendentes')
            ->assertDontSee('Atalhos');
        $card = collect($page->instance()->indicators())->firstWhere('label', 'Aguardando execução');
        $page->assertSee($card['url']);
        $this->assertSame(1, $card['count']);
        $this->assertStringContainsString('awaiting_execution', $card['url']);
        $this->get($card['url'])->assertOk();
        $limited = TenantMembership::factory()->create();
        $this->activate($limited);
        $this->roleFor($limited, PermissionKey::AssetsManage);
        $this->actingAs($limited->user)->get('/app/'.$limited->tenant->slug)->assertOk()->assertDontSee('Resumo da operação')->assertDontSee('Certificados não publicados')->assertDontSee('Certificados publicados');
    }

    public function test_overview_groups_active_orders_without_counting_discrepancies_twice(): void
    {
        $this->roleFor($this->member, PermissionKey::WorkOrdersReconcile);
        $actor = $this->member->user;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $input = array_replace($this->base, ['customer_location_id' => null, 'location_kind' => 'other',
            'location_name' => 'Porto fictício', 'difference_reason' => 'Mudança solicitada']);
        $action = app(RecordExecutionItem::class);
        $action->create($actor, $this->order, (string) Str::uuid(), $input);
        $action->create($actor, $this->order, (string) Str::uuid(), ['asset_id' => $this->second->id] + $input);
        $this->assertGreaterThanOrEqual(2, $this->order->executionDiscrepancies()->count());
        $this->releasedOrder([['service_id' => $this->base['service_id'], 'asset_type_id' => $this->first->asset_type_id, 'quantity' => '1', 'planned_mode' => 'field']]);

        $page = Livewire::test(Overview::class);
        $cards = collect($page->instance()->indicators())->where('group', 'Ordens de serviço');
        $this->assertSame(['Aguardando execução' => 1, 'Em execução' => 1, 'Concluídas' => 0], $cards->pluck('count', 'label')->all());
        $page->assertDontSee('Com divergências pendentes');
        foreach ($cards as $card) {
            $page->assertSee($card['url']);
            parse_str(parse_url($card['url'], PHP_URL_QUERY), $params);
            Livewire::withQueryParams($params)->test(ListWorkOrders::class)->assertCountTableRecords($card['count']);
        }
        Livewire::withQueryParams([])->test(ListWorkOrders::class)->filterTable('active_orders')
            ->assertCountTableRecords(2)->assertCanSeeTableRecords([$this->order])
            ->filterTable('pending_discrepancies')->assertCountTableRecords(1)->assertCanSeeTableRecords([$this->order]);
    }

    public function test_execution_form_suggests_the_service_deadline_and_preserves_a_manual_date(): void
    {
        Service::findOrFail($this->base['service_id'])->update([
            'recurrence_value' => 1, 'recurrence_unit' => 'months', 'recurrence_source' => 'procedure',
        ]);
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $planned = $this->order->releasedRevision->items()->sole()->id;
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $this->order->id, 'planned' => $planned])
            ->fillForm($this->base)
            ->assertFormSet([
                'next_intervention.next_due_date' => '2025-02-03', 'next_intervention.source' => 'procedure',
                'next_intervention.recurrence_value' => 1, 'next_intervention.recurrence_unit' => 'months',
            ])
            ->set('data.performed_on', '2025-01-31')
            ->assertFormSet(['next_intervention.next_due_date' => '2025-02-28'])
            ->set('data.next_intervention.next_due_date', '2025-03-05')
            ->set('data.performed_on', '2025-01-15')
            ->assertFormSet(['next_intervention.next_due_date' => '2025-03-05'])
            ->call('save')->assertHasFormErrors(['next_intervention.notes'])
            ->set('data.next_intervention.notes', 'Data combinada com o cliente.')
            ->call('save')->assertHasNoFormErrors()->assertRedirect();

        $item = ServiceExecutionItem::sole();
        $this->assertSame('2025-03-05', $item->currentTechnicalRecord->data['next_intervention']['next_due_date']);
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $this->order->id, 'item' => $item->id])
            ->assertFormSet(['next_intervention.next_due_date' => '2025-03-05'])
            ->callAction(TestAction::make('clearIntervention')->schemaComponent('nextIntervention'))
            ->assertFormSet(['next_intervention.next_due_date' => null, 'next_intervention.recurrence_value' => null])
            ->set('data.change_reason', 'Cliente retirou o prazo.')
            ->call('save')->assertHasNoFormErrors()->assertRedirect();
        $this->assertArrayNotHasKey('next_intervention', $item->refresh()->currentTechnicalRecord->data);
    }

    public function test_execution_form_uses_the_initial_service_period_when_finishing_a_pending_item(): void
    {
        $service = Service::findOrFail($this->base['service_id']);
        $service->update(['recurrence_value' => 6, 'recurrence_unit' => 'months', 'recurrence_source' => 'technical']);
        $item = app(RecordExecutionItem::class)->create($this->member->user, $this->order, (string) Str::uuid(),
            ['status' => 'pending', 'performed_on' => null, 'technical' => []] + $this->base);
        $service->update(['recurrence_value' => 12]);
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $this->order->id, 'item' => $item->id])
            ->set('data.performed_on', '2025-02-11')
            ->set('data.status', 'performed')
            ->assertFormSet(['next_intervention.next_due_date' => '2025-08-11', 'next_intervention.recurrence_value' => 6])
            ->call('save')->assertHasNoFormErrors()->assertRedirect();
        $this->assertSame('2025-08-11', $item->refresh()->currentTechnicalRecord->data['next_intervention']['next_due_date']);
    }

    public function test_next_intervention_form_and_asset_detail(): void
    {
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $planned = $this->order->releasedRevision->items()->sole()->id;
        $due = ['next_due_date' => '2027-04-03', 'source' => 'customer'];
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $this->order->id, 'planned' => $planned])
            ->fillForm($this->base + ['next_intervention' => $due])->assertSee('Próxima intervenção')->call('save')->assertHasNoFormErrors()->assertRedirect();
        $item = ServiceExecutionItem::sole();
        $this->assertSame('2027-04-03', $item->currentTechnicalRecord->data['next_intervention']['next_due_date']);
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $this->order->id, 'item' => $item->id])
            ->assertFormSet(['next_intervention.next_due_date' => '2027-04-03'])->assertSee('Versões do registro técnico');
        $page = Livewire::test(ViewAsset::class, ['record' => $this->first->id])
            ->assertSee('Próximas intervenções')->assertSee('03/04/2027')->assertSee('Previsões aguardam confirmação técnica.')
            ->assertDontSee('Abrir execução')
            ->mountAction('interventionHistory', arguments: ['service_id' => $item->service_id])->assertActionMounted('interventionHistory');
        $content = $page->instance()->getMountedAction()->getModalContent()->render();
        $this->assertStringContainsString('03/04/2027', $content);
        $this->assertStringContainsString('Abrir execução', $content);
        Livewire::test(ListAssets::class)
            ->filterTable('interventions', ['due_from' => '2027-04-01', 'due_to' => '2027-04-04'])
            ->assertCanSeeTableRecords([$this->first])->assertSee('03/04/2027')
            ->filterTable('interventions', ['due_from' => '2028-01-01', 'due_to' => null])
            ->assertCanNotSeeTableRecords([$this->first]);

    }

    public function test_execution_item_form_discard_in_browser(): void
    {
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $planned = $this->order->releasedRevision->items()->sole()->id;
        $fixture = $this->get('/app/'.$this->member->tenant->slug.'/work-orders/'.$this->order->id.'/itens-execucao?planned='.$planned)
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
