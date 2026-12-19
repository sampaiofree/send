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
use App\Filament\Resources\AssetResource\Pages\ViewAsset;
use App\Filament\Resources\WorkOrderResource\Pages\ServiceExecutionItemPage;
use App\Filament\Resources\WorkOrderResource\Pages\ViewWorkOrder;
use App\Models\Asset;
use App\Models\Service;
use App\Models\ServiceExecutionItem;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use App\Services\Executions\PlannedItemProgress;
use App\Services\Files\PrivateFiles;
use App\Services\Interventions\CurrentDueDateQuery;
use Carbon\CarbonImmutable;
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
            $assets[] = app(SaveAsset::class)->execute($actor, null, ['customer_id' => $order->customer_id, 'asset_type_id' => $this->first->asset_type_id, 'status' => 'active', 'tag' => 'MAN-'.$index]);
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

        $repeat = $action->create($actor, $order, (string) Str::uuid(), ['repeated_from_item_id' => $occurrences[0]->id, 'planned_item_id' => $line->id] + $this->base);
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

    public function test_quantified_service_repeats_do_not_add_decimal_quantities(): void
    {
        $actor = $this->member->user;
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'field', 'requires_asset' => false]);
        $order = $this->releasedOrder([['service_id' => $service->id, 'quantity' => '2.500', 'planned_mode' => 'field']]);
        $line = $order->releasedRevision->items()->sole();
        $action = app(RecordExecutionItem::class);
        $input = ['service_id' => $service->id, 'asset_id' => null, 'quantity' => '1.250'] + $this->base;
        $first = $action->create($actor, $order, (string) Str::uuid(), $input);
        $repeat = $action->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $line->id, 'repeated_from_item_id' => $first->id, 'quantity' => '0.750'] + $input);
        $this->assertCount(0, $repeat->discrepancies);
        $second = $action->create($actor, $order, (string) Str::uuid(), $input);
        $this->assertSame($line->id, $second->planned_item_id);
        $this->assertCount(0, $second->discrepancies);
        $progress = app(PlannedItemProgress::class)->calculate($line, $line->executionItems()->get());
        $this->assertNull($progress['identified']);
        $this->assertSame('2.500', $progress['executed']);
        $this->assertSame('0.000', $progress['outstanding']);
        $largerRepeat = $action->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $line->id, 'repeated_from_item_id' => $first->id,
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
        $order = app(SaveDirectWorkOrder::class)->execute($actor, ['customer_id' => $this->order->customer_id, 'direct_reason' => 'Comparação fictícia',
            'scope' => 'Homologação de comparação', 'coordinator_membership_id' => $this->member->id, 'default_location_id' => $this->base['customer_location_id'], 'items' => $items]);

        return app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), ['authorized_by_name' => 'Demo', 'method' => 'email', 'reference' => 'REF-COMPARATIVO', 'occurred_at' => '2025-01-02 10:30:00']);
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
        $absent = $action->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $plannedB, 'asset_id' => $this->second->id, 'status' => 'not_performed', 'performed_on' => null, 'non_execution_reason' => 'Não localizado'] + $this->base);
        $substitute = $action->create($actor, $order, (string) Str::uuid(), ['planned_item_id' => $plannedB, 'asset_id' => $replacement->id, 'difference_reason' => 'Substituição no local'] + $this->base);
        $extra = $action->create($actor, $order, (string) Str::uuid(), ['asset_id' => $additional->id, 'difference_reason' => 'Equipamento adicional'] + $this->base);
        $this->assertSame('not_performed', $absent->discrepancies()->sole()->kind);
        $this->assertSame('substitution', $substitute->discrepancies()->sole()->kind);
        $this->assertSame('additional', $extra->discrepancies()->sole()->kind);
        $this->assertSame($snapshot, $order->releasedRevision->snapshot);
        $this->assertSame(4, $order->executionItems()->count());
        $repeat = $action->create($actor, $order, (string) Str::uuid(), ['repeated_from_item_id' => $first->id, 'planned_item_id' => $plannedA] + $this->base);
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
            'repeated_from_item_id' => $item->id, 'planned_item_id' => $item->planned_item_id,
            'performed_on' => '2025-01-02', 'next_intervention' => ['next_due_date' => '2027-02-01', 'source' => 'procedure'],
        ] + $this->base);
        $this->assertNotSame($item->id, $older->id);
        $this->assertSame($item->id, $query->forAsset($actor, $this->first)->sole()['item']->id);
        $otherService = Service::factory()->create(['active' => true, 'execution_modes' => 'field', 'requires_asset' => true]);
        $otherService->assetTypeLinks()->create(['asset_type_id' => $this->first->asset_type_id]);
        $action->create($actor, $this->order, (string) Str::uuid(), ['service_id' => $otherService->id, 'difference_reason' => 'Serviço adicional', 'next_intervention' => ['next_due_date' => '2027-05-03', 'source' => 'customer']] + $this->base);
        $this->assertEqualsCanonicalizing(['due_today', 'upcoming'], $query->forAsset($actor, $this->first)->pluck('date_state')->all());
        $newer = $action->create($actor, $this->order, (string) Str::uuid(), [
            'repeated_from_item_id' => $item->id, 'planned_item_id' => $item->planned_item_id, 'performed_on' => '2026-12-01',
        ] + $this->base);
        $this->assertSame('undefined', $query->forAsset($actor, $this->first)->firstWhere('item.id', $newer->id)['date_state']);
        $action->create($actor, $this->order, (string) Str::uuid(), [
            'repeated_from_item_id' => $newer->id, 'planned_item_id' => $newer->planned_item_id, 'performed_on' => '2026-12-01', 'next_intervention' => ['next_due_date' => '2027-01-01', 'source' => 'customer'],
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
