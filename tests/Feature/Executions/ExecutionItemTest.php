<?php

namespace Tests\Feature\Executions;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Actions\WorkOrders\SaveDirectWorkOrder;
use App\Enums\ExecutionItemStatus;
use App\Enums\PermissionKey;
use App\Filament\Resources\WorkOrderResource\Pages\ServiceExecutionItemPage;
use App\Filament\Resources\WorkOrderResource\Pages\ViewWorkOrder;
use App\Models\Asset;
use App\Models\Service;
use App\Models\ServiceExecutionItem;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use App\Services\Files\PrivateFiles;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;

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
        $this->first = app(SaveAsset::class)->execute($member->user, null, $assetData + ['tag' => 'MAN-A']);
        $this->second = app(SaveAsset::class)->execute($member->user, null, $assetData + ['tag' => 'MAN-B']);
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'field', 'requires_asset' => true]);
        $service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $location = $customer->locations()->sole()->id;
        $plan = ['customer_id' => $customer->id, 'direct_reason' => 'Demo', 'scope' => 'Calibração', 'coordinator_membership_id' => $member->id, 'default_location_id' => $location,
            'items' => [['service_id' => $service->id, 'asset_type_id' => $type->id, 'quantity' => '1', 'planned_mode' => 'field']]];
        $order = app(SaveDirectWorkOrder::class)->execute($member->user, $plan);
        $this->order = app(ReleaseWorkOrder::class)->execute($member->user, $order, $order->fingerprint(), ['authorized_by_name' => 'Demo', 'method' => 'email', 'reference' => 'REF-FICTICIO', 'occurred_at' => '2025-01-02 10:30:00']);
        $this->base = ['mode' => 'field', 'customer_location_id' => $location, 'service_id' => $service->id, 'quantity' => '1', 'status' => 'performed', 'performed_on' => '2025-01-03', 'asset_id' => $this->first->id, 'technical' => ['results' => '10,00 bar']];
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
        $second = $action->create($this->member->user, $this->order, (string) Str::uuid(), ['asset_id' => $this->second->id, 'difference_reason' => 'Adicional encontrado', 'service_execution_id' => $first->service_execution_id] + $this->base);
        $this->assertNull($second->planned_item_id);
        $this->assertSame('additional', $second->discrepancies()->sole()->kind);
        $this->assertSame($snapshot, $this->order->releasedRevision->snapshot);
        $this->assertSame('in_progress', $this->order->refresh()->operational_status->value);
        $this->assertSame(1, $this->order->executions()->count());
        $first = $action->update($this->member->user, $first, $action->fingerprint($first), ['technical' => ['results' => '10,01 bar'], 'change_reason' => 'Transcrição corrigida'] + $this->base);
        $this->assertSame(2, $first->currentTechnicalRecord->version_no);
        $this->assertSame('10,00 bar', $first->technicalRecords()->oldest('version_no')->first()->data['results']);
        $this->assertDenied(fn () => $first->technicalRecords()->first()->update(['data' => []]));
        $this->assertDenied(fn () => $first->delete());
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
        $replacement = app(SaveAsset::class)->execute($actor, null, $assetData + ['tag' => 'MAN-C']);
        $additional = app(SaveAsset::class)->execute($actor, null, $assetData + ['tag' => 'MAN-D']);
        $plan = $this->order->planningData();
        $plan['items'] = [
            ['service_id' => $this->base['service_id'], 'asset_id' => $this->first->id, 'quantity' => '1', 'planned_mode' => 'field'],
            ['service_id' => $this->base['service_id'], 'asset_id' => $this->second->id, 'quantity' => '1', 'planned_mode' => 'field'],
        ];
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), ['authorized_by_name' => 'Demo', 'method' => 'email', 'reference' => 'REF-TROCA', 'occurred_at' => '2025-01-02 10:30:00']);
        $revision = $order->releasedRevision;
        $snapshot = $revision->snapshot;
        [$plannedA, $plannedB] = $revision->items()->pluck('id')->all();
        $action = app(RecordExecutionItem::class);
        $first = $action->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $plannedA] + $this->base);
        $context = ['service_execution_id' => $first->service_execution_id];
        $absent = $action->create($actor, $order, (string) Str::uuid(), $context + ['planned_item_id' => $plannedB, 'asset_id' => $this->second->id, 'status' => 'not_performed', 'performed_on' => null, 'non_execution_reason' => 'Não localizado'] + $this->base);
        $substitute = $action->create($actor, $order, (string) Str::uuid(), $context + ['planned_item_id' => $plannedB, 'asset_id' => $replacement->id, 'difference_reason' => 'Substituição no local'] + $this->base);
        $extra = $action->create($actor, $order, (string) Str::uuid(), $context + ['asset_id' => $additional->id, 'difference_reason' => 'Equipamento adicional'] + $this->base);
        $this->assertSame('not_performed', $absent->discrepancies()->sole()->kind);
        $this->assertSame('substitution', $substitute->discrepancies()->sole()->kind);
        $this->assertSame('additional', $extra->discrepancies()->sole()->kind);
        $this->assertSame($snapshot, $order->releasedRevision->snapshot);
        $this->assertSame(4, $order->executionItems()->count());
        $repeat = $action->create($actor, $order, (string) Str::uuid(), $context + ['repeated_from_item_id' => $first->id, 'planned_item_id' => $plannedA] + $this->base);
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
        Livewire::test(ViewWorkOrder::class, ['record' => $this->order->id])->set('tab', 'executions')->assertSee('Itens planejados')->assertSee('Registrar execução');
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $this->order->id, 'planned' => $planned])->fillForm($this->base)->call('save')->assertHasNoFormErrors()->assertRedirect();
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
        $page = Livewire::test(ServiceExecutionItemPage::class, ['record' => $this->order->id])
            ->fillForm(['service_id' => $this->base['service_id'], 'mode' => 'field'])
            ->callAction(TestAction::make('registerAsset')->schemaComponent('asset_id'), ['asset_type_id' => $this->first->asset_type_id, 'tag' => 'NOVO-1'])
            ->assertHasNoActionErrors();
        $asset = Asset::query()->where('tag', 'NOVO-1')->sole();
        $this->assertSame($this->order->customer_id, $asset->customer_id);
        $page->assertFormSet(['asset_id' => $asset->id])->fillForm(['status' => 'performed', 'performed_on' => '2025-01-03', 'customer_location_id' => $this->base['customer_location_id']])
            ->call('save')->assertHasNoFormErrors()->assertRedirect();
        $this->assertSame($asset->id, $this->order->executionItems()->sole()->asset_id);
    }

    public function test_execution_item_form_discard_in_browser(): void
    {
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $fixture = $this->get('/app/'.$this->member->tenant->slug.'/work-orders/'.$this->order->id.'/itens-execucao')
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
