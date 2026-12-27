<?php

namespace Tests\Feature\CustomerRequests;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Enums\PermissionKey as Key;
use App\Filament\Resources\AssetTypeResource\Pages\EditAssetType;
use App\Filament\Resources\CustomerRequestResource\Pages\CreateCustomerRequest;
use App\Filament\Resources\CustomerRequestResource\Pages\EditCustomerRequest;
use App\Filament\Resources\CustomerRequestResource\Pages\ViewCustomerRequest;
use App\Models\AssetType;
use App\Models\CustomerRequest;
use App\Models\Service;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\AssetTypes\SpecificationValidator;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\AssetFixture;

class RequestEquipmentTest extends AuthorizationTestCase
{
    private User $actor;

    private int $customer;

    private AssetType $type;

    private ManageCustomerRequests $requests;

    private array $fields;

    protected function setUp(): void
    {
        parent::setUp();
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, Key::CustomersManage, Key::AssetsManage, Key::AssetTypesManage, Key::CustomerRequestsView, Key::CustomerRequestsManage, Key::CustomerRequestsConvert, Key::ProposalsManage);
        $this->actor = $member->user;
        $this->actingAs($this->actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $this->customer = $this->customer('Indústria Fictícia');
        $this->requests = app(ManageCustomerRequests::class);
        $this->type = app(SaveAssetType::class)->execute($this->actor, null, [
            'name' => 'Medidor', 'active' => true, 'fields' => [
                ['label' => 'Capacidade', 'type' => 'decimal', 'required' => true, 'min' => '0', 'max' => '200', 'unit' => 'bar'],
                ['label' => 'Digital', 'type' => 'boolean', 'required' => false],
                ['label' => 'Conector', 'type' => 'string', 'required' => true],
                ['label' => 'Fabricante', 'type' => 'string', 'required' => false],
                ['required' => false, 'label' => 'Escala', 'type' => 'string', 'max_length' => 4],
                ['required' => false, 'label' => 'Sensor', 'type' => 'select', 'options' => ['A', 'B']],
                ['required' => false, 'label' => 'Leituras', 'type' => 'integer', 'min' => '0'],
                ['required' => false, 'label' => 'Aquisição', 'type' => 'date'],
            ],
        ]);
        $this->fields = $this->type->currentVersion->schema['fields'];
    }

    private function customer(string $name): int
    {
        return app(ManageCustomers::class)->save($this->actor, null, ['person_type' => 'company', 'legal_name' => $name])->id;
    }

    private function change(array $fields): void
    {
        $this->type = app(SaveAssetType::class)->execute($this->actor, $this->type, ['name' => 'Medidor', 'active' => true, 'fields' => $fields], $this->type->current_version_id);
    }

    private function invalid(callable $operation, string $field): void
    {
        try {
            $operation();
            $this->fail('Valor inválido aceito');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey($field, $failure->errors());
        }
    }

    private function row(array $values = []): array
    {
        return ['description' => 'Conferir faixa', 'quantity' => 1, 'asset_type_id' => $this->type->id, 'asset_type_version_id' => $this->type->current_version_id, 'equipment_data' => $values];
    }

    private function save(array ...$items): CustomerRequest
    {
        return $this->requests->save($this->actor, ['customer_id' => $this->customer, 'items' => $items]);
    }

    public function test_all_fields_are_optional_in_requests_and_completion_rules_only_apply_to_technical_review(): void
    {
        $keys = array_column($this->fields, 'key');
        [$capacity, , $connector] = $keys;
        $version = $this->type->currentVersion;
        $this->assertSame(['manufacturer', 'model', ...$keys], array_column($version->requestFields(), 'key'));
        $request = $this->save($this->row());
        $this->assertNull($request->items->sole()->equipment_data);
        $form = Livewire::test(EditCustomerRequest::class, ['record' => $request->id]);
        $row = array_key_first($form->get('data.items'));
        foreach ($keys as $key) {
            $form->assertFormFieldIsVisible("items.$row.equipment_data.$key")
                ->assertFormFieldExists("items.$row.equipment_data.$key", fn ($field) => ! $field->isRequired());
        }
        $form->call('save')->assertHasNoFormErrors();
        $this->assertNull($request->refresh()->items->sole()->equipment_data);
        $validator = app(SpecificationValidator::class);
        $this->invalid(fn () => $validator->values($version->schema, []), "specifications.$capacity");
        $this->invalid(fn () => $validator->values($version->schema, [$capacity => '0']), "specifications.$connector");
        $validator->values($version->schema, [$capacity => '0', $connector => 'ok']);
        $this->invalid(fn () => $this->save($this->row(['inventado' => 'x'])), 'items.0.equipment_data.inventado');
        Livewire::test(EditAssetType::class, ['record' => $this->type->id])->assertDontSee('Exibir na solicitação')->call('save')->assertHasNoFormErrors();
        $this->assertSame(1, $this->type->versions()->count());
        $this->assertArrayNotHasKey('request_attributes', $version->schema);
        $this->assertSame(['manufacturer', 'model', ...$keys], array_column($version->fresh()->requestFields(), 'key'));
        $this->invalid(fn () => $this->save($this->row(['model' => str_repeat('M', 161)])), 'items.0.equipment_data.model');
        $this->invalid(fn () => $this->save($this->row(['manufacturer' => str_repeat('A', 161)])), 'items.0.equipment_data.manufacturer');
    }

    public function test_numeric_range_is_optional_in_requests_and_uses_the_recorded_unit(): void
    {
        $this->change([['label' => 'Faixa de medição', 'type' => 'range', 'required' => true, 'unit' => '°C']]);
        $field = $this->type->currentVersion->schema['fields'][0];
        $key = $field['key'];
        $request = $this->save($this->row([$key => ['from' => '', 'to' => null]]));
        $this->assertNull($request->items->sole()->equipment_data);
        $form = Livewire::test(EditCustomerRequest::class, ['record' => $request->id]);
        $path = 'items.'.array_key_first($form->get('data.items')).".equipment_data.$key";
        $form->assertFormFieldIsVisible("$path.from")->assertFormFieldIsVisible("$path.to")
            ->set("data.$path.from", '0')->call('save')->assertHasErrors("data.$path.to")
            ->assertSet("data.$path.from", '0')->set("data.$path.from", '')
            ->call('save')->assertHasNoFormErrors();
        $this->assertNull($request->refresh()->items->sole()->equipment_data);
        $this->invalid(fn () => $this->save($this->row([$key => ['to' => '300']])), "items.0.equipment_data.$key.from");
        $this->invalid(fn () => $this->save($this->row([$key => ['from' => '2', 'to' => '-3']])), "items.0.equipment_data.$key.to");
        $request = $this->save($this->row([$key => ['from' => '-50,25', 'to' => '300']]));
        $this->change([array_replace($field, ['unit' => 'K'])]);
        $this->assertSame([['Faixa de medição', '-50,25 a 300 °C']], $request->refresh()->items->sole()->reportedFields());
        $form = Livewire::test(EditCustomerRequest::class, ['record' => $request->id]);
        $path = 'data.items.'.array_key_first($form->get('data.items')).".equipment_data.$key";
        $form->assertSet("$path.from", '-50.25')->assertSet("$path.to", '300')
            ->set("$path.from", '-50')->call('save')->assertHasNoFormErrors();
        $this->assertSame([['Faixa de medição', '-50 a 300 °C']], $request->refresh()->items->sole()->reportedFields());
    }

    public function test_selection_can_resolve_its_version_but_technical_values_must_match_the_version_shown(): void
    {
        $selection = $this->row();
        unset($selection['asset_type_version_id']);
        $request = $this->save($selection);
        $this->assertSame($this->type->current_version_id, $request->items->sole()->asset_type_version_id);
        $selection['equipment_data'] = [$this->fields[0]['key'] => '12'];
        $this->invalid(fn () => $this->save($selection), 'items.0.asset_type_id');
    }

    public function test_basic_fields_are_optional_for_types_without_technical_fields_and_follow_each_item(): void
    {
        $type = app(SaveAssetType::class)->execute($this->actor, null, ['name' => 'Termômetro', 'active' => true, 'fields' => []]);
        $row = ['asset_type_id' => $type->id, 'description' => 'Calibrar', 'quantity' => 1];
        $values = ['manufacturer' => 'Fábrica A', 'model' => 'T-10'];
        $request = $this->save($row, $row + ['equipment_data' => $values]);
        $this->assertSame($type->current_version_id, $request->items[0]->asset_type_version_id);
        $this->assertNull($request->items[0]->equipment_data);
        $this->assertSame([['Fabricante', 'Fábrica A'], ['Modelo', 'T-10']], $request->items[1]->reportedFields());
        $this->invalid(fn () => $this->save($row + ['asset_type_version_id' => $this->type->current_version_id]), 'items.0.asset_type_id');
        $this->invalid(fn () => $this->save(['description' => 'Sem tipo', 'quantity' => 1, 'equipment_data' => $values]), 'items.0.equipment_data.manufacturer');
    }

    public function test_existing_type_with_one_basic_field_gets_both_without_modifying_saved_versions(): void
    {
        $legacy = $this->type->versions()->create([
            'version_no' => 2,
            'schema' => ['fields' => [], 'request_attributes' => ['model']],
            'created_by_membership_id' => $this->actor->memberships()->sole()->id,
        ]);
        $this->type->currentVersion()->associate($legacy);
        $this->type->save();
        $row = ['asset_type_id' => $this->type->id, 'asset_type_version_id' => $legacy->id, 'description' => 'Conferir', 'quantity' => 1];
        $request = $this->save($row + ['equipment_data' => ['model' => 'Anterior']]);
        Livewire::test(EditAssetType::class, ['record' => $this->type->id])
            ->assertFormFieldDoesNotExist('request_attributes')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame($legacy->id, $this->type->fresh()->current_version_id);
        $this->assertSame(['model'], $legacy->fresh()->schema['request_attributes']);
        $this->assertSame([['Modelo', 'Anterior']], $request->refresh()->items->sole()->reportedFields());
        $form = Livewire::test(EditCustomerRequest::class, ['record' => $request->id]);
        $key = array_key_first($form->get('data.items'));
        $form->assertSet("data.items.$key.equipment_data.model", 'Anterior')
            ->assertSet("data.items.$key.equipment_data.manufacturer", null)
            ->set("data.items.$key.equipment_data.manufacturer", 'Fábrica B')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame([['Fabricante', 'Fábrica B'], ['Modelo', 'Anterior']], $request->refresh()->items->sole()->reportedFields());
    }

    public function test_custom_technical_manufacturer_does_not_override_the_basic_field(): void
    {
        $key = $this->fields[3]['key'];
        $definitions = array_column($this->type->currentVersion->requestFields(), 'label', 'key');
        $this->assertSame('Fabricante', $definitions['manufacturer']);
        $this->assertSame('Fabricante (campo técnico)', $definitions[$key]);
        $saved = $this->save($this->row(['manufacturer' => 'Fábrica A', $key => 'Fábrica B']))->items->sole();
        $this->assertSame('Fábrica A', $saved->equipment_data['manufacturer']);
        $this->assertSame('Fábrica B', $saved->equipment_data[$key]);
    }

    public function test_partial_validation_and_batch_insert_update_remove_first_and_reopen_historical_version(): void
    {
        [$capacity, $digital, , , $text, $select, $integer, $date] = array_column($this->fields, 'key');
        $fields = $this->fields;
        foreach ([$capacity => '200,001', $digital => 'talvez', $text => 'longo', $select => 'C', $integer => '1.1', $date => '2026-02-30'] as $key => $value) {
            $this->invalid(fn () => $this->save($this->row(), $this->row([$key => $value])), "items.1.equipment_data.$key");
        }
        $values = [$capacity => '0,00', $digital => '0', $text => 'abc', $select => 'B', $integer => 0, $date => '2026-02-28'];
        $r = $this->save($this->row(), $this->row($values));
        $second = $r->items[1];
        $this->assertSame('0.00', $second->equipment_data[$capacity]);
        $this->assertFalse($second->equipment_data[$digital]);
        $this->assertSame('0', $second->equipment_data[$integer]);
        $input = $r->draftData();
        array_shift($input['items']);
        $input['items'][0]['equipment_data'][$capacity] = '12,5';
        $fields[0] = array_replace($fields[0], ['label' => 'Novo rótulo', 'unit' => 'psi']);
        $this->change($fields);
        $r = $this->requests->save($this->actor, $input, $r, 1);
        $this->assertSame($second->id, $r->items->sole()->id);
        $this->assertSame($second->asset_type_version_id, $r->items->sole()->asset_type_version_id);
        Livewire::test(EditCustomerRequest::class, ['record' => $r->id])->assertSee('Capacidade')->assertDontSee('Novo rótulo')->call('save')->assertHasNoFormErrors();
        Livewire::test(ViewCustomerRequest::class, ['record' => $r->id])->assertSee('12,5 bar')->assertSee('Não')->assertSee('28/02/2026')->assertDontSee('Novo rótulo');
        $this->requests->submit($this->actor, $r, 3);
    }

    public function test_previous_asset_version_suggests_only_compatible_values_and_preserves_blanks(): void
    {
        [$capacity, $digital, $connector, $other, $text, $select, $integer] = array_column($this->fields, 'key');
        $asset = AssetFixture::existing(['customer_id' => $this->customer, 'asset_type_id' => $this->type->id, 'asset_type_version_id' => $this->type->current_version_id, 'status' => 'active', 'manufacturer' => 'Alfa', 'model' => 'M100', 'specifications' => [$capacity => '100', $digital => false, $connector => 'M12', $other => 'Fabricante do sensor', $text => 'abc', $select => 'B', $integer => '15']]);
        $before = $asset->fresh()->getAttributes();
        $fields = $this->fields;
        $fields[0]['unit'] = 'psi';
        $fields[4]['type'] = 'integer';
        $fields[5]['options'] = ['A', 'C'];
        $fields[6]['max'] = '10';
        $this->change($fields);
        $form = Livewire::test(CreateCustomerRequest::class)->set('data.customer_id', $this->customer);
        $key = array_key_first($form->get('data.items'));
        $path = "data.items.$key";
        $form->set("$path.description", 'Revisar')->set("$path.asset_id", $asset->id)->assertSee('Sugestão do cadastro')
            ->assertSet("$path.asset_type_version_id", $this->type->current_version_id)->assertSet("$path.equipment_data.manufacturer", 'Alfa')
            ->assertSet("$path.equipment_data.$digital", '0')->assertNotified('Confirme os dados com o cliente');
        foreach ([$text, $capacity, $select, $integer] as $field) {
            $this->assertNull($form->get("$path.equipment_data.$field"));
        }
        $form->assertSet("$path.equipment_data.$connector", 'M12')
            ->assertSet("$path.equipment_data.$other", 'Fabricante do sensor');
        $this->assertStringNotContainsString('unit_price', json_encode([$form->snapshot, $form->effects]));
        $form->set("$path.equipment_data.manufacturer", 'Beta')->set("$path.equipment_data.model", '')->call('create')->assertHasNoFormErrors()->assertRedirect();
        $r = CustomerRequest::sole();
        $edit = Livewire::test(EditCustomerRequest::class, ['record' => $r->id]);
        $key = array_key_first($edit->get('data.items'));
        $edit->assertSet("data.items.$key.equipment_data.manufacturer", 'Beta')->assertSet("data.items.$key.equipment_data.model", null)
            ->assertSet("data.items.$key.equipment_data.$digital", '0')->call('save')->assertHasNoFormErrors();
        $this->requests->submit($this->actor, $r, 2);
        $converter = app(ConvertCustomerRequest::class);
        $data = $converter->prepare($this->actor, $r->id);
        $this->assertNull($data['items'][0]['technical_instructions']);
        $service = Service::factory()->create(['active' => true, 'requires_asset' => true, 'compatibility_mode' => 'all', 'execution_modes' => 'laboratory']);
        $data['items'][0] = array_replace($data['items'][0], ['service_id' => $service->id, 'classification_hint' => 'non_accredited', 'unit_price' => '20.00']);
        $converter->execute($this->actor, $r->id, $data + ['model_type' => 'commercial']);
        $this->assertSame($before, $asset->fresh()->getAttributes());
        app(SaveAsset::class)->execute($this->actor, $asset, [
            'customer_id' => $this->customer, 'asset_type_id' => $this->type->id, 'manufacturer' => 'Marca posterior', 'model' => 'Modelo posterior',
        ]);
        Livewire::test(ViewCustomerRequest::class, ['record' => $r->id])->assertSee('Beta')->assertDontSee('Marca posterior')->assertDontSee('Modelo posterior');
    }

    public function test_unknown_fields_and_concurrent_configuration_are_rejected_without_losing_values(): void
    {
        $capacity = $this->fields[0]['key'];
        $form = Livewire::test(CreateCustomerRequest::class)->set('data.customer_id', $this->customer);
        $key = array_key_first($form->get('data.items'));
        $path = "data.items.$key";
        $form->set("$path.description", 'Revisar')->set("$path.asset_type_id", $this->type->id)
            ->set("$path.equipment_data.unknown_key", 'injetado')->call('create')->assertHasErrors("$path.equipment_data.unknown_key");
        $form->set("$path.equipment_data", [$capacity => '0,5']);
        $fields = $this->fields;
        $fields[0]['label'] = 'Outro nome';
        $this->change($fields);
        $form->call('create')->assertHasErrors("$path.asset_type_id")->assertSet("$path.equipment_data.$capacity", '0,5')->assertSee('Capacidade');
        $this->assertSame(0, CustomerRequest::count());
    }

    public function test_change_can_be_cancelled_and_only_the_affected_row_is_reset(): void
    {
        $second = app(SaveAssetType::class)->execute($this->actor, null, ['name' => 'Sonda', 'active' => true, 'fields' => []]);
        $other = $this->customer('Outra empresa');
        $form = Livewire::test(CreateCustomerRequest::class)->set('data.customer_id', $this->customer);
        $key = array_key_first($form->get('data.items'));
        $path = "data.items.$key";
        $form->set("$path.asset_type_id", $this->type->id)->set("$path.equipment_data.manufacturer", 'Teste')
            ->set("$path.calibration_points", '0 e 50')->set("$path.asset_type_id", $second->id)
            ->assertActionMounted('replaceEquipment')->call('unmountAction')->assertSet("$path.asset_type_id", (string) $this->type->id)
            ->assertSet("$path.equipment_data.manufacturer", 'Teste')
            ->set('data.customer_id', $other)->assertActionMounted('replaceEquipment')->call('unmountAction')
            ->assertSet("$path.equipment_data.manufacturer", 'Teste')
            ->set("$path.asset_type_id", $second->id)->callMountedAction()->assertSet("$path.equipment_data", [])
            ->assertSet("$path.calibration_points", '0 e 50')->assertDontSee('Capacidade');
    }

    public function test_inline_fields_preserve_other_rows_and_show_technical_errors_on_the_affected_item(): void
    {
        $capacity = $this->fields[0]['key'];
        $request = $this->save($this->row([$capacity => '12']), ['quantity' => 10, 'description' => 'Conferir a balança']);
        $form = Livewire::test(EditCustomerRequest::class, ['record' => $request->id]);
        [$first, $second] = array_keys($form->get('data.items'));
        $path = "data.items.$first";
        $form->assertSet("data.items.$second.quantity", '10')
            ->assertSeeInOrder(['data-column="quantity"', 'Editar item', 'Dados do equipamento', 'Instruções do serviço'], false)
            ->assertSee('openItemDetails')
            ->set("data.items.$second.description", 'Balança digital')
            ->assertFormFieldDoesNotExist("items.$first.tag")
            ->set("$path.asset_type_id", null)->assertActionMounted('replaceEquipment')->call('unmountAction')
            ->assertSet("$path.asset_type_version_id", $this->type->current_version_id)
            ->assertSet("$path.equipment_data.$capacity", '12')
            ->assertSet("data.items.$second.description", 'Balança digital')
            ->set("$path.equipment_data.$capacity", '201')
            ->call('save')->assertHasErrors("$path.equipment_data.$capacity")
            ->assertHasNoErrors("data.items.$second.equipment_data.$capacity")
            ->assertSee('send-item has-errors');

        $this->assertSame(1, $request->refresh()->version);
        $form->set("$path.equipment_data.$capacity", '15')
            ->call('save')->assertHasNoFormErrors()->assertRedirect();
        $items = $request->refresh()->items;
        $this->assertSame('15', $items[0]->equipment_data[$capacity]);
        $this->assertSame('Balança digital', $items[1]->description);
    }

    public function test_two_types_keep_their_versions_after_removing_the_first_row_in_filament(): void
    {
        $other = app(SaveAssetType::class)->execute($this->actor, null, [
            'active' => true, 'name' => 'Termômetro', 'fields' => [['label' => 'Sensor da sonda', 'type' => 'string', 'required' => true]],
        ]);
        $key = $other->currentVersion->schema['fields'][0]['key'];
        $request = $this->save($this->row(['manufacturer' => 'Alfa']), [
            'quantity' => 1, 'description' => 'Verificar sonda', 'asset_type_id' => $other->id, 'asset_type_version_id' => $other->current_version_id,
            'equipment_data' => [$key => 'Pt100'],
        ]);
        $id = $request->items[1]->id;
        $form = Livewire::test(EditCustomerRequest::class, ['record' => $request->id])->assertSee('Capacidade')->assertSee('Sensor da sonda');
        [$first, $second] = array_keys($form->get('data.items'));
        $form->callAction(TestAction::make('delete')->schemaComponent('items')->arguments(['item' => $first]))
            ->call('$refresh')->assertDontSee('Capacidade')->assertSet("data.items.$second.equipment_data.$key", 'Pt100')
            ->set("data.items.$second.equipment_data.$key", 'Pt1000')->call('save')->assertHasNoFormErrors()->assertRedirect();
        $item = $request->refresh()->items->sole();
        $this->assertSame($id, $item->id);
        $this->assertSame($other->current_version_id, $item->asset_type_version_id);
        $this->assertSame([$key => 'Pt1000'], $item->equipment_data);
        Livewire::test(ViewCustomerRequest::class, ['record' => $request->id])->assertSee('Pt1000')->assertDontSee('Alfa');
    }

    public function test_foreign_versions_rows_and_customer_equipment_cannot_be_imported(): void
    {
        $other = $this->customer('Cliente B');
        $asset = AssetFixture::existing(['customer_id' => $other, 'asset_type_id' => $this->type->id, 'status' => 'active', 'manufacturer' => 'Marca exclusiva B']);
        $form = Livewire::test(CreateCustomerRequest::class)->set('data.customer_id', $this->customer);
        $key = array_key_first($form->get('data.items'));
        $form->set("data.items.$key.asset_id", $asset->id);
        $this->assertStringNotContainsString('Marca exclusiva B', json_encode([$form->snapshot, $form->effects]));
        $this->invalid(fn () => $this->save(['asset_id' => $asset->id, 'quantity' => 1, 'description' => 'Verificar']), 'items.0.asset_id');
        $r = $this->save($this->row());
        $otherRequest = $this->save($this->row());
        $this->invalid(fn () => $this->requests->save($this->actor, $otherRequest->draftData(), $r, 1), 'items.0.asset_type_id');
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, Key::AssetTypesManage);
        $foreignType = app(SaveAssetType::class)->execute($foreign->user, null, ['active' => true, 'name' => 'Outro laboratório', 'fields' => []]);
        $this->activate($this->actor->memberships()->sole());
        $this->invalid(fn () => $this->save(['asset_type_version_id' => $foreignType->current_version_id] + $this->row()), 'items.0.asset_type_id');
        $this->invalid(fn () => $this->save(['asset_type_id' => $foreignType->id] + $this->row()), 'items.0.asset_type_id');
    }

    public function test_legacy_range_is_editable_and_transmitted_without_reinterpretation(): void
    {
        // Simulate an item written before migration 000052, with a type but no version.
        $r = $this->save();
        $r->items()->create([
            'customer_id' => $this->customer, 'asset_type_id' => $this->type->id,
            'description' => 'Revisar', 'quantity' => 1, 'measurement_range' => 'Antiga',
        ]);
        $form = Livewire::test(EditCustomerRequest::class, ['record' => $r->id])
            ->assertSee('Faixa informada na solicitação original')->assertDontSee('Dados do equipamento');
        $key = array_key_first($form->get('data.items'));
        $form->set("data.items.$key.measurement_range", '0 a 12')->call('save')->assertHasNoFormErrors();
        $this->requests->submit($this->actor, $r, 2);
        $this->assertNull($r->refresh()->items->sole()->asset_type_version_id);
        $this->assertNull($r->items->sole()->equipment_data);
        $this->assertSame('Faixa: 0 a 12', app(ConvertCustomerRequest::class)->prepare($this->actor, $r->id)['items'][0]['technical_instructions']);
    }
}
