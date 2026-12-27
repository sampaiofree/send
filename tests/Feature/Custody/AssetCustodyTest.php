<?php

namespace Tests\Feature\Custody;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Custody\RecordAssetCustody;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Enums\AssetCustodyEventType;
use App\Enums\PermissionKey;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\AssetCustodyEventResource\Pages\ListAssetCustodyEvents;
use App\Filament\Resources\CustomerRequestResource\Pages\ViewCustomerRequest;
use App\Filament\Resources\WorkOrderResource\Pages\ServiceExecutionItemPage;
use App\Filament\Resources\WorkOrderResource\Pages\ViewWorkOrder;
use App\Livewire\ServiceCases\CaseCustody;
use App\Models\Asset;
use App\Models\AssetCustodyEvent;
use App\Models\AssetType;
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
use Tests\Fixtures\AssetFixture;
use Tests\Fixtures\WorkOrderFixture;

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
        $this->type = app(SaveAssetType::class)->execute($manager->user, null, ['name' => 'Manômetro', 'active' => true, 'fields' => []]);
        $data = ['customer_id' => $customer->id, 'asset_type_id' => $this->type->id, 'status' => 'active'];
        $this->asset = AssetFixture::existing($data + ['tag' => 'CUST-A', 'customer_location_id' => $customer->locations()->sole()->id, 'location_detail' => 'ROV']);
        $this->second = AssetFixture::existing($data + ['tag' => 'CUST-B']);
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'laboratory', 'requires_asset' => true]);
        $service->assetTypeLinks()->create(['asset_type_id' => $this->type->id]);
        $this->order = WorkOrderFixture::accepted($manager->user, [
            'customer_id' => $customer->id, 'direct_reason' => 'Recebimento antecipado', 'coordinator_membership_id' => $manager->id,
            'scope' => 'Calibração fictícia', 'items' => [['service_id' => $service->id, 'asset_id' => $this->asset->id, 'quantity' => '1', 'planned_mode' => 'laboratory']],
        ]);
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

    public function test_request_drawer_uses_its_customer_without_prices_and_cancelled_request_stays_returnable(): void
    {
        $this->activate($this->manager);
        $this->roleFor($this->manager, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsCancel);
        $requests = app(ManageCustomerRequests::class);
        $service = Service::factory()->create(['active' => true, 'default_classification' => 'non_accredited']);
        $service->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '98765.44']);
        $request = $requests->save($this->manager->user, ['customer_id' => $this->order->customer_id, 'items' => [
            ['service_id' => $service->id, 'quantity' => 1, 'description' => 'SOMENTE TEXTO'],
        ]]);
        $this->assertFalse($this->manager->user->can('recordCustody', $request));
        $this->activate($this->receiver);
        $this->assertFalse($this->receiver->user->can('recordCustody', $request));
        $this->roleFor($this->receiver, PermissionKey::CustomerRequestsView);
        $this->actingAs($this->receiver->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->receiver->tenant);
        $this->assertSame(0, $request->custodyEvents()->count());
        DB::enableQueryLog();
        $page = Livewire::test(ViewCustomerRequest::class, ['record' => $request->id])->assertActionHidden('edit')->mountAction('receive');
        $drawer = $page->instance()->mountedActionSchema0->toHtml();
        $this->assertStringContainsString('A observação e o anexo valem para todos os selecionados.', $drawer);
        $this->assertStringNotContainsString('Cadastrar novo equipamento', $drawer);
        $delivered = AssetFixture::existing(['customer_id' => $request->customer_id, 'asset_type_id' => $this->type->id, 'tag' => 'ENTREGA-REAL']);
        $page->set('mountedActions.0.data.asset_ids', [$delivered->id])
            ->set('mountedActions.0.data.occurred_at', '2026-01-01 09:00:00')
            ->callMountedAction()->assertHasNoActionErrors()->assertSee('ENTREGA-REAL')->assertSee('Recebido');
        $list = Livewire::withQueryParams(['filters' => ['customer_request_id' => ['value' => $request->id]]])->test(ListAssetCustodyEvents::class);
        $list->assertCountTableRecords(1)->mountAction('receive')->assertSet('mountedActions.0.data.customer_request_id', $request->id)
            ->set('mountedActions.0.data.asset_ids', [$this->asset->id])->set('mountedActions.0.data.occurred_at', '2026-01-01 10:00:00')
            ->callMountedAction()->assertHasNoActionErrors()->assertCountTableRecords(2);
        DB::disableQueryLog();
        foreach ([$page, $list] as $rendered) {
            $this->assertDoesNotMatchRegularExpression('/98765\.44|98\.765,44|suggested_price|unit_price|payment_terms/', $rendered->html(false).json_encode([$rendered->snapshot, $rendered->effects]));
        }
        $this->assertDoesNotMatchRegularExpression('/suggested_price|unit_price|select \* from .proposal_revisions./i', implode("\n", array_column(DB::getQueryLog(), 'query')));
        $selection = [$this->asset->id, $this->second->id];
        $page->mountAction('receive')
            ->set('mountedActions.0.data.asset_ids', $selection)
            ->set('mountedActions.0.data.condition_notes', 'Manter a observação')
            ->set('mountedActions.0.data.occurred_at', '2026-01-01 11:00:00')
            ->callMountedAction()->assertHasActionErrors(['asset_ids'])
            ->assertDispatched('form-validation-error')
            ->assertSet('mountedActions.0.data.asset_ids', $selection)
            ->assertSet('mountedActions.0.data.condition_notes', 'Manter a observação');
        $this->assertSame(2, $request->custodyEvents()->count());
        $this->invalidReceiptAcrossContexts();
        $this->activate($this->manager);
        $edited = $requests->save($this->manager->user, ['customer_id' => $request->customer_id, 'items' => []], $request, 1);
        $requests->cancel($this->manager->user, $edited, 2, 'Desistência');
        $this->activate($this->receiver);
        $event = $request->custodyEvents()->where('asset_id', $this->asset->id)->sole();
        Livewire::test(ViewCustomerRequest::class, ['record' => $request->id])->assertSee('Cancelada')->assertSee('ENTREGA-REAL')->assertActionHidden('receive');
        Livewire::test(ListAssetCustodyEvents::class)->callAction(TestAction::make('returned')->table($event), ['occurred_at' => '2026-01-02 09:00:00'])->assertHasNoActionErrors();
        $this->assertSame(3, $request->custodyEvents()->count());
        $this->record(AssetCustodyEventType::Received, ['occurred_at' => '2026-01-03 09:00:00']);
        $this->assertSame(3, AssetCustodyEvent::query()->latestPerAssetAndOrder()->count());
    }

    private function invalidReceiptAcrossContexts(): void
    {
        try {
            $this->record(AssetCustodyEventType::Received, ['occurred_at' => '2026-01-02 09:00:00']);
            $this->fail('Entrada simultânea em OS aceita.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('asset_ids', $failure->errors());
        }
    }

    public function test_request_event_constraints_and_evidence_are_scoped_to_origin_and_customer(): void
    {
        Storage::fake('private');
        $this->activate($this->manager);
        $this->roleFor($this->manager, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage);
        $other = app(ManageCustomers::class)->save($this->manager->user, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente fictício']);
        $otherAsset = AssetFixture::existing(['customer_id' => $other->id, 'asset_type_id' => $this->type->id, 'status' => 'active']);
        $request = app(ManageCustomerRequests::class)->save($this->manager->user, ['customer_id' => $other->id, 'items' => []]);
        $this->activate($this->receiver);
        $this->roleFor($this->receiver, PermissionKey::CustomerRequestsView);
        $file = $this->record(AssetCustodyEventType::Received, evidence: UploadedFile::fake()->image('outra.png'))->sole()->evidence;
        $input = ['asset_ids' => [$otherAsset->id], 'occurred_at' => '2026-01-01 09:00:00'];
        $record = fn ($data, $image = null) => app(RecordAssetCustody::class)->execute($this->receiver->user, $request, (string) Str::uuid(), AssetCustodyEventType::Received, $data, $image);
        foreach (['asset_ids' => [$this->asset->id], 'evidence_file_id' => $file->id, 'work_order_id' => $this->order->id] as $field => $value) {
            try {
                $record([$field => $value] + $input);
                $this->fail('Vínculo indevido aceito.');
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey($field, $failure->errors());
            }
        }
        $event = $record($input, UploadedFile::fake()->image('recebido.png'))->sole();
        $this->assertSame($event->evidence_file_id, app(PrivateFiles::class)->read($this->receiver->user, $event->evidence->identifier)[0]->id);
        foreach ([['customer_request_id' => null], ['work_order_id' => $this->order->id], ['evidence_file_id' => $file->id]] as $changes) {
            try {
                DB::table('asset_custody_events')->where('id', $event->id)->update($changes);
                $this->fail('Vínculo inválido persistido.');
            } catch (QueryException $failure) {
                $this->assertContains($failure->errorInfo[1], [3819, 1452]);
            }
        }
        $this->activate($this->manager);
        $this->assertFalse($this->manager->user->can('download', $event->evidence));
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::CustomerRequestsView, PermissionKey::CustodyRecord);
        $this->assertFalse($foreign->user->can('download', $event->evidence));
        $this->assertDenied(fn () => app(RecordAssetCustody::class)->execute($foreign->user, $request, (string) Str::uuid(), AssetCustodyEventType::Received, $input));
    }

    public function test_receive_before_release_preserves_order_and_tracks_individual_events(): void
    {
        $key = (string) Str::uuid();
        $plan = $this->order->fingerprint();
        $received = $this->record(AssetCustodyEventType::Received, ['asset_ids' => [$this->asset->id, $this->second->id], 'condition_notes' => 'Recebidos com embalagem.'], $key);
        $this->assertCount(2, $received);
        $this->assertSame($this->asset->customer_location_id, $this->asset->fresh()->customer_location_id);
        $this->assertSame('ROV', $this->asset->fresh()->location_detail);
        $this->assertCount(0, $this->asset->locationMovements()->get());
        $retry = $this->record(AssetCustodyEventType::Received, ['asset_ids' => [$this->second->id, $this->asset->id]], $key);
        $this->assertSame($received->pluck('id')->sort()->values()->all(), $retry->pluck('id')->sort()->values()->all());
        $this->assertSame(WorkOrderStatus::Planning, $this->order->refresh()->operational_status);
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
        $otherAsset = AssetFixture::existing(['customer_id' => $otherCustomer->id, 'asset_type_id' => $this->type->id, 'status' => 'active']);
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

    public function test_two_existing_assets_and_one_quick_registration_keep_individual_histories(): void
    {
        $this->actingAs($this->receiver->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->receiver->tenant);
        $case = WorkOrderFixture::attachCase($this->order);
        $page = Livewire::test(CaseCustody::class, ['caseId' => $case->id])->mountTableAction('addEquipment');
        foreach ([$this->asset, $this->second] as $existing) {
            $page->set('mountedActions.0.data.asset_id', $existing->id)
                ->set('mountedActions.0.data.receive_now', true)
                ->set('mountedActions.0.data.condition_notes', 'Embalagens íntegras')
                ->set('mountedActions.0.data.occurred_at', '2025-01-03 09:00:00');
            $key = $page->get('mountedActions.0.data.registration_key');
            $page->callMountedAction(['another' => true])->assertHasNoActionErrors()
                ->assertSet('mountedActions.0.data.asset_id', null)
                ->assertSet('mountedActions.0.data.receive_now', false);
            $this->assertEmpty($page->get('mountedActions.0.data.condition_notes'));
            $this->assertNotEmpty($key);
            $this->assertNotSame($key, $page->get('mountedActions.0.data.registration_key'));
        }
        $page->callAction(TestAction::make('registerAsset')->schemaComponent('asset_id', 'mountedActionSchema0'), ['asset_type_id' => $this->type->id, 'tag' => 'CUST-C'])
            ->assertHasNoActionErrors();
        $assets = Asset::query()->orderBy('id')->get();
        $this->assertCount(3, $assets->pluck('internal_code')->unique());
        $page->assertSet('mountedActions.0.data.asset_id', $assets->last()->id)
            ->set('mountedActions.0.data.receive_now', true)
            ->set('mountedActions.0.data.condition_notes', 'Embalagens íntegras')
            ->set('mountedActions.0.data.occurred_at', '2025-01-03 09:00:00')
            ->callMountedAction()->assertHasNoActionErrors()->assertCountTableRecords(3);
        foreach ($assets as $asset) {
            $page->assertSee($asset->internal_code);
            $this->assertSame('Embalagens íntegras', $this->order->custodyEvents()->where('asset_id', $asset->id)->sole()->condition_notes);
        }
    }

    public function test_new_equipment_can_be_registered_inside_receipt_drawer(): void
    {
        $this->actingAs($this->receiver->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->receiver->tenant);
        $case = WorkOrderFixture::attachCase($this->order);
        $page = Livewire::test(CaseCustody::class, ['caseId' => $case->id])->mountTableAction('addEquipment');
        $page->callAction(TestAction::make('registerAsset')->schemaComponent('asset_id', 'mountedActionSchema0'), ['asset_type_id' => $this->type->id, 'tag' => 'NOVO-CUST'])
            ->assertHasNoActionErrors();
        $asset = Asset::query()->where('tag', 'NOVO-CUST')->sole();
        $this->assertDatabaseHas('service_case_assets', ['service_case_id' => $case->id, 'asset_id' => $asset->id]);
        $this->assertSame(0, $this->order->custodyEvents()->count());
        $this->assertSame($this->order->customer_id, $asset->customer_id);
        $page->assertSet('mountedActions.0.data.asset_id', $asset->id)
            ->set('mountedActions.0.data.receive_now', true)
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
        $order = $this->order;
        $order = app(ReleaseWorkOrder::class)->execute($manager->user, $order, $order->fingerprint());
        $item = app(RecordExecutionItem::class)->create($manager->user, $order, (string) Str::uuid(), [
            'mode' => 'laboratory', 'service_id' => $order->releasedRevision->items->sole()->service_id, 'asset_id' => $this->asset->id, 'quantity' => '1', 'status' => 'performed', 'performed_on' => '2025-01-03',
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
