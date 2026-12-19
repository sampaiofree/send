<?php

namespace Tests\Feature\Custody;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Custody\RecordAssetCustody;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Actions\WorkOrders\SaveDirectWorkOrder;
use App\Enums\AssetCustodyEventType;
use App\Enums\PermissionKey;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\AssetCustodyEventResource\Pages\ListAssetCustodyEvents;
use App\Filament\Resources\WorkOrderResource\Pages\ServiceExecutionItemPage;
use App\Filament\Resources\WorkOrderResource\Pages\ViewWorkOrder;
use App\Models\Asset;
use App\Models\AssetCustodyEvent;
use App\Models\AssetType;
use App\Models\SectorCatalog;
use App\Models\Service;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use App\Services\Files\PrivateFiles;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;

class AssetCustodyTest extends AuthorizationTestCase
{
    private TenantMembership $manager;

    private TenantMembership $receiver;

    private WorkOrder $order;

    private Asset $asset;

    private Asset $second;

    private AssetType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = $manager = TenantMembership::factory()->create();
        $this->activate($manager);
        $this->roleFor($manager, PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::AssetsManage);
        $customer = app(ManageCustomers::class)->save($manager->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente de custódia fictício', 'new_locations' => [['name' => 'Embarcação fictícia', 'type' => 'vessel']]]);
        $this->type = app(SaveAssetType::class)->execute($manager->user, null, ['name' => 'Manômetro (Demo)', 'active' => true, 'fields' => []]);
        $data = ['customer_id' => $customer->id, 'asset_type_id' => $this->type->id, 'status' => 'active'];
        $this->asset = app(SaveAsset::class)->execute($manager->user, null, $data + ['tag' => 'CUST-A', 'customer_location_id' => $customer->locations()->sole()->id, 'sector_catalog_id' => SectorCatalog::query()->where('name', 'ROV')->sole()->id]);
        $this->second = app(SaveAsset::class)->execute($manager->user, null, $data + ['tag' => 'CUST-B']);
        $this->order = app(SaveDirectWorkOrder::class)->execute($manager->user, ['customer_id' => $customer->id, 'direct_reason' => 'Recebimento antecipado', 'items' => []]);
        $this->receiver = TenantMembership::factory()->for($manager->tenant)->create();
        $this->roleFor($this->receiver, PermissionKey::CustodyRecord, PermissionKey::AssetsManage);
        $this->activate($this->receiver);
    }

    private function record(AssetCustodyEventType $type, array $data = [], ?string $key = null, ?UploadedFile $evidence = null)
    {
        return app(RecordAssetCustody::class)->execute($this->receiver->user, $this->order, $key ?? (string) Str::uuid(), $type, $data + [
            'asset_ids' => [$this->asset->id], 'occurred_at' => '2025-01-03 09:00:00',
        ], $evidence);
    }

    public function test_receive_before_release_preserves_order_and_tracks_individual_events(): void
    {
        $key = (string) Str::uuid();
        $plan = $this->order->fingerprint();
        $received = $this->record(AssetCustodyEventType::Received, ['asset_ids' => [$this->asset->id, $this->second->id], 'condition_notes' => 'Recebidos com embalagem.'], $key);
        $this->assertCount(2, $received);
        $this->assertSame($this->asset->customer_location_id, $this->asset->fresh()->customer_location_id);
        $this->assertSame($this->asset->customer_location_sector_id, $this->asset->fresh()->customer_location_sector_id);
        $this->assertCount(0, $this->asset->locationMovements()->get());
        $retry = $this->record(AssetCustodyEventType::Received, ['asset_ids' => [$this->second->id, $this->asset->id]], $key);
        $this->assertSame($received->pluck('id')->sort()->values()->all(), $retry->pluck('id')->sort()->values()->all());
        $this->assertSame(WorkOrderStatus::Draft, $this->order->refresh()->operational_status);
        $this->assertNull($this->order->document_number_id);
        $this->assertSame($plan, $this->order->fingerprint());
        $this->assertSame(0, $this->order->executionItems()->count());
        $this->assertNull($received->first()->execution_item_id);
        $this->record(AssetCustodyEventType::ConditionChecked, ['condition_notes' => 'Identificação e integridade conferidas.', 'occurred_at' => '2025-01-03 10:00:00']);
        $this->record(AssetCustodyEventType::Released, ['occurred_at' => '2025-01-03 11:00:00']);
        $returned = $this->record(AssetCustodyEventType::Returned, ['occurred_at' => '2025-01-03 12:00:00'])->sole();
        $this->assertSame(AssetCustodyEventType::Returned, $returned->event_type);
        $this->assertSame(2, AssetCustodyEvent::query()->latestPerAssetAndOrder()->count());
        $this->assertSame(AssetCustodyEventType::Received, AssetCustodyEvent::query()->latestPerAssetAndOrder()->where('asset_id', $this->second->id)->sole()->event_type);
        $this->assertSame(5, $this->order->custodyEvents()->count());
        $this->assertDenied(fn () => $returned->update(['condition_notes' => 'Alteração']));
        $this->assertDenied(fn () => $returned->delete());
        $this->record(AssetCustodyEventType::Received, ['occurred_at' => '2025-01-04 09:00:00']);
        $this->assertSame(AssetCustodyEventType::Received, $this->order->custodyEvents()->where('asset_id', $this->asset->id)->latest('id')->first()->event_type);
    }

    public function test_invalid_transitions_and_cross_customer_and_permissions_are_denied(): void
    {
        foreach ([AssetCustodyEventType::Returned, AssetCustodyEventType::Released] as $type) {
            try {
                $this->record($type);
                $this->fail('Invalid event accepted');
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey('asset_ids', $failure->errors());
            }
        }
        $event = $this->record(AssetCustodyEventType::Received)->sole();
        try {
            $this->record(AssetCustodyEventType::Received);
            $this->fail('Duplicate receipt accepted');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('asset_ids', $failure->errors());
        }
        try {
            $this->record(AssetCustodyEventType::Returned, ['occurred_at' => '2025-01-01 12:00:00']);
            $this->fail('Chronology reversed');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('occurred_at', $failure->errors());
        }
        $this->activate($this->manager);
        $otherCustomer = app(ManageCustomers::class)->save($this->manager->user, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente']);
        $otherAsset = app(SaveAsset::class)->execute($this->manager->user, null, ['customer_id' => $otherCustomer->id, 'asset_type_id' => $this->type->id, 'status' => 'active']);
        $this->assertDenied(fn () => app(RecordAssetCustody::class)->execute($this->manager->user, $this->order, (string) Str::uuid(), AssetCustodyEventType::Returned, ['asset_ids' => [$this->asset->id], 'occurred_at' => '2025-01-03 12:00:00']));
        $this->activate($this->receiver);
        try {
            $this->record(AssetCustodyEventType::Received, ['asset_ids' => [$this->second->id, $otherAsset->id]]);
            $this->fail('Cross-customer group accepted');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('asset_ids', $failure->errors());
        }
        $this->assertSame(1, $this->order->custodyEvents()->count());
        try {
            DB::table('asset_custody_events')->where('id', $event->id)->update(['asset_id' => $otherAsset->id]);
            $this->fail('Composite constraint failed');
        } catch (QueryException $failure) {
            $this->assertSame(1452, $failure->errorInfo[1]);
        }
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::CustodyRecord);
        $this->assertDenied(fn () => app(RecordAssetCustody::class)->execute($other->user, $this->order, (string) Str::uuid(), AssetCustodyEventType::Received, ['asset_ids' => [$this->second->id], 'occurred_at' => '2025-01-03 09:00:00']));
    }

    public function test_evidence_is_private_and_shared_between_assets(): void
    {
        Storage::fake('private');
        $key = (string) Str::uuid();
        $data = ['asset_ids' => [$this->asset->id, $this->second->id]];
        $events = $this->record(AssetCustodyEventType::Received, $data, $key, UploadedFile::fake()->image('receipt.png'));
        $file = $events->first()->evidence;
        $this->assertSame($file->id, $events->last()->evidence_file_id);
        $this->assertSame($file->id, app(PrivateFiles::class)->read($this->receiver->user, $file->identifier)[0]->id);
        $this->record(AssetCustodyEventType::Received, $data, $key, UploadedFile::fake()->image('receipt.png'));
        $this->assertCount(1, Storage::disk('private')->allFiles());
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::CustodyRecord);
        $this->assertDenied(fn () => app(PrivateFiles::class)->read($other->user, $file->identifier));
    }

    public function test_receipt_page_can_register_equipment_in_draft_and_return_it(): void
    {
        $this->actingAs($this->receiver->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->receiver->tenant);
        Livewire::test(ViewWorkOrder::class, ['record' => $this->order->id])->assertActionVisible('equipmentReceipts')->assertActionHidden('release');
        $page = Livewire::withQueryParams(['filters' => ['work_order_id' => ['value' => (string) $this->order->id]]])->test(ListAssetCustodyEvents::class)->mountAction('receive')
            ->assertSet('mountedActions.0.data.work_order_id', $this->order->id)
            ->set('mountedActions.0.data.asset_ids', [$this->asset->id])
            ->set('mountedActions.0.data.occurred_at', '2025-01-03 09:00:00')
            ->callMountedAction()->assertHasNoActionErrors();
        $event = AssetCustodyEvent::sole();
        $page->assertCanSeeTableRecords([$event])->callAction(TestAction::make('returned')->table($event), ['occurred_at' => '2025-01-03 12:00:00'])->assertHasNoActionErrors();
        $this->assertSame(AssetCustodyEventType::Returned, $this->order->custodyEvents()->latest('id')->first()->event_type);
    }

    public function test_new_equipment_can_be_registered_inside_receipt_drawer(): void
    {
        $this->actingAs($this->receiver->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->receiver->tenant);
        $page = Livewire::test(ListAssetCustodyEvents::class)->mountAction('receive')
            ->set('mountedActions.0.data.work_order_id', $this->order->id);
        $page->callAction(TestAction::make('registerAsset')->schemaComponent('asset_ids', 'mountedActionSchema0'), ['asset_type_id' => $this->type->id, 'tag' => 'NOVO-CUST'])
            ->assertHasNoActionErrors();
        $asset = Asset::query()->where('tag', 'NOVO-CUST')->sole();
        $this->assertSame($this->order->customer_id, $asset->customer_id);
        $page->assertSet('mountedActions.0.data.asset_ids', [$asset->id])
            ->set('mountedActions.0.data.occurred_at', '2025-01-03 09:00:00')
            ->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame($asset->id, $this->order->custodyEvents()->sole()->asset_id);
    }

    public function test_receive_then_execute_then_return_preserves_initial_custody_event(): void
    {
        $receipt = $this->record(AssetCustodyEventType::Received)->sole();
        $manager = $this->manager;
        $this->activate($manager);
        $this->roleFor($manager, PermissionKey::ExecutionsRecord);
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'laboratory', 'requires_asset' => true]);
        $service->assetTypeLinks()->create(['asset_type_id' => $this->type->id]);
        $order = app(SaveDirectWorkOrder::class)->execute($manager->user, [
            'customer_id' => $this->order->customer_id, 'direct_reason' => 'Recebimento antecipado', 'coordinator_membership_id' => $manager->id,
            'scope' => 'Calibração fictícia', 'items' => [['service_id' => $service->id, 'asset_id' => $this->asset->id, 'quantity' => '1', 'planned_mode' => 'laboratory']],
        ], $this->order, $this->order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($manager->user, $order, $order->fingerprint(), ['authorized_by_name' => 'Cliente demo', 'method' => 'email', 'reference' => 'REF-CUST', 'occurred_at' => '2025-01-03 10:00:00']);
        $item = app(RecordExecutionItem::class)->create($manager->user, $order, (string) Str::uuid(), [
            'mode' => 'laboratory', 'service_id' => $service->id, 'asset_id' => $this->asset->id, 'quantity' => '1', 'status' => 'performed', 'performed_on' => '2025-01-03',
        ]);
        $this->activate($this->receiver);
        $returned = $this->record(AssetCustodyEventType::Returned, ['occurred_at' => '2025-01-03 12:00:00'])->sole();
        $this->assertSame($item->id, $returned->execution_item_id);
        $this->assertNull($receipt->refresh()->execution_item_id);
        $this->assertSame('in_progress', $order->refresh()->operational_status->value);
        $this->actingAs($this->receiver->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->receiver->tenant);
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $order->id, 'item' => $item->id])->assertSee('Devolvido')->assertSee('Consultar recebimento');
    }
}
