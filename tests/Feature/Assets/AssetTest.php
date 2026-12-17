<?php

namespace Tests\Feature\Assets;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Customers\ManageCustomers;
use App\Enums\AssetStatus;
use App\Enums\PermissionKey;
use App\Filament\Resources\AssetResource\Pages\CreateAsset;
use App\Filament\Resources\AssetResource\Pages\EditAsset;
use App\Filament\Resources\AssetResource\Pages\EditAssetSpecifications;
use App\Filament\Resources\AssetResource\Pages\ListAssets;
use App\Filament\Resources\AssetResource\Pages\ViewAsset;
use App\Filament\Resources\CustomerResource\Pages\ViewCustomer;
use App\Filament\Resources\CustomerResource\RelationManagers\AssetsRelationManager;
use App\Models\ActivityLog;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\TenantMembership;
use App\Services\AssetTypes\SpecificationValidator;
use DOMDocument;
use DOMXPath;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;

class AssetTest extends AuthorizationTestCase
{
    private function manager(): TenantMembership
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::AssetsManage, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage);

        return $member;
    }

    private function customer(TenantMembership $member): Customer
    {
        return app(ManageCustomers::class)->save($member->user, null, [
            'person_type' => 'company', 'legal_name' => 'Cliente fictício',
            'new_locations' => [['name' => 'Instalação demo', 'type' => 'site']],
        ]);
    }

    private function type(TenantMembership $member, array $fields = []): AssetType
    {
        return app(SaveAssetType::class)->execute($member->user, null, [
            'name' => 'Instrumento demo', 'active' => true, 'fields' => $fields,
        ]);
    }

    private function data(Customer $customer, AssetType $type, array $values = []): array
    {
        return [
            'customer_id' => $customer->id, 'asset_type_id' => $type->id,
            'asset_type_version_id' => $type->current_version_id, 'status' => 'active',
            'specifications' => $values,
        ];
    }

    private function fields(): array
    {
        return [
            ['label' => 'Texto', 'type' => 'string', 'required' => true, 'max_length' => 20],
            ['label' => 'Inteiro', 'type' => 'integer', 'required' => true, 'min' => '0'],
            ['label' => 'Decimal', 'type' => 'decimal', 'required' => true, 'unit' => 'bar'],
            ['label' => 'Digital', 'type' => 'boolean', 'required' => true],
            ['label' => 'Data', 'type' => 'date', 'required' => true],
            ['label' => 'Seleção', 'type' => 'select', 'required' => true, 'options' => ['A', 'B']],
        ];
    }

    private function invalid(callable $action, string $field): void
    {
        try {
            $action();
            $this->fail('Invalid data accepted.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey($field, $failure->errors());
        }
    }

    public function test_six_fields_no_tag_or_serial_and_immutable_schema(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $type = $this->type($member, $this->fields());
        $keys = array_column($type->currentVersion->schema['fields'], 'key');
        $values = array_combine($keys, ['Exemplo', '10', '100.000000000000000001', false, '2026-12-17', 'B']);
        $data = $this->data($customer, $type, $values);
        $save = app(SaveAsset::class);
        foreach (['<b>x</b>', '-1', 'not decimal', 'x', '2026-02-30', 'C'] as $index => $invalid) {
            $bad = array_replace($values, [$keys[$index] => $invalid]);
            $this->invalid(fn () => $save->execute($member->user, null, array_replace($data, ['specifications' => $bad])), 'specifications.'.$keys[$index]);
        }
        $asset = $save->execute($member->user, null, $data + ['internal_code' => 'FORGED', 'tenant_id' => 999]);
        $this->assertSame('EQP-000001', $asset->internal_code);
        $this->assertCount(count($values), $asset->fresh()->specifications);
        $this->assertSame($values, array_replace($values, $asset->fresh()->specifications));
        $this->assertNull($asset->tag);
        $this->assertNull($asset->serial_number);
        $this->assertSame('EQP-000002', $save->execute($member->user, null, $data)->internal_code);
        $oldVersion = $type->currentVersion;
        $type = app(SaveAssetType::class)->execute($member->user, $type, [
            'name' => 'Instrumento demo', 'active' => true, 'fields' => array_slice($oldVersion->schema['fields'], 1),
        ], $oldVersion->id);
        $this->invalid(fn () => $save->execute($member->user, null, $data), 'asset_type_id');
        $this->invalid(fn () => $save->execute($member->user, $asset, array_replace($data, ['asset_type_version_id' => $type->current_version_id])), 'asset_type_id');
        $asset = $save->execute($member->user, $asset, $data + ['name' => 'Atualizado']);
        $this->assertSame($oldVersion->id, $asset->asset_type_version_id);
        $this->assertCount(count($values), $asset->fresh()->specifications);
        $this->assertSame($values, array_replace($values, $asset->fresh()->specifications));
        $this->assertSame('Texto', $asset->schemaVersion->schema['fields'][0]['label']);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'asset', 'action' => 'asset.updated', 'customer_id' => $customer->id]);
        $this->assertDenied(fn () => $asset->delete());
        $this->assertDenied(fn () => Asset::query()->delete());
        $this->assertDenied(fn () => Asset::query()->update(['internal_code' => 'FORGED']));
        $this->assertDenied(function () use ($asset) {
            $asset->internal_code = 'FORGED';
            $asset->save();
        });
    }

    public function test_possible_duplicates_are_scoped_and_allowed_after_confirmation(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $otherCustomer = $this->customer($member);
        $type = $this->type($member);
        $data = $this->data($customer, $type) + ['tag' => 'TAG-01', 'serial_number' => 'S-01'];
        $save = app(SaveAsset::class);
        $first = $save->execute($member->user, null, $data);
        $this->invalid(fn () => $save->execute($member->user, null, array_replace($data, ['tag' => null])), 'confirm_duplicates');
        $this->invalid(fn () => $save->execute($member->user, null, array_replace($data, ['serial_number' => null])), 'confirm_duplicates');
        $second = $save->execute($member->user, null, $data + ['confirm_duplicates' => true]);
        $this->assertNotSame($first->internal_code, $second->internal_code);
        $this->assertCount(1, Asset::query()->possibleDuplicates($customer->id, 'TAG-01', 'S-01', $first->id)->get());
        $save->execute($member->user, null, array_replace($data, ['customer_id' => $otherCustomer->id]));
        $this->assertCount(2, Asset::query()->possibleDuplicates($customer->id, 'TAG-01', 'S-01')->get());
    }

    public function test_inactive_links_can_be_retained_but_not_created(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $type = $this->type($member);
        $location = $customer->locations()->sole();
        $data = $this->data($customer, $type) + ['customer_location_id' => $location->id];
        $save = app(SaveAsset::class);
        $asset = $save->execute($member->user, null, $data);
        $manage = app(ManageCustomers::class);
        $manage->changeStatus($member->user, $customer, false, $location);
        $this->invalid(fn () => $save->execute($member->user, null, $data), 'customer_location_id');
        app(SaveAssetType::class)->execute($member->user, $type, ['name' => $type->name, 'active' => false, 'fields' => []], $type->current_version_id);
        $this->invalid(fn () => $save->execute($member->user, null, array_replace($data, ['customer_location_id' => null])), 'asset_type_id');
        $manage->changeStatus($member->user, $customer, false);
        $this->invalid(fn () => $save->execute($member->user, null, $data), 'customer_id');
        $asset = $save->execute($member->user, $asset, array_replace($data, ['status' => 'out_of_service']));
        $this->assertSame(AssetStatus::OutOfService, $asset->status);
        $this->assertSame($location->id, $asset->customer_location_id);
    }

    public function test_tenant_policy_and_mysql_constraints(): void
    {
        $first = $this->manager();
        $customer = $this->customer($first);
        $type = $this->type($first);
        $asset = app(SaveAsset::class)->execute($first->user, null, $this->data($customer, $type));
        $second = $this->manager();
        $own = $this->customer($second);
        $another = $this->customer($second);
        $ownType = $this->type($second);
        $otherType = $this->type($second);
        $ownData = $this->data($own, $ownType);
        $save = app(SaveAsset::class);
        $this->assertNull(Asset::find($asset->id));
        $this->assertDenied(fn () => $save->execute($second->user, $asset, $ownData));
        $this->assertDenied(fn () => $save->saveSpecifications($second->user, $asset, $asset->asset_type_version_id, [], []));
        $this->invalid(fn () => $save->execute($second->user, null, array_replace($ownData, ['customer_id' => $customer->id])), 'customer_id');
        $this->invalid(fn () => $save->execute($second->user, null, $ownData + ['customer_location_id' => $another->locations()->sole()->id]), 'customer_location_id');
        $this->invalid(fn () => $save->execute($second->user, null, array_replace($ownData, ['asset_type_version_id' => $otherType->current_version_id])), 'asset_type_id');
        $ownAsset = $save->execute($second->user, null, $ownData);
        $this->assertSame($asset->internal_code, $ownAsset->internal_code);
        foreach ([
            ['customer_id' => $customer->id],
            ['customer_location_id' => $another->locations()->sole()->id],
            ['asset_type_version_id' => $otherType->current_version_id],
            ['asset_type_id' => $type->id],
            ['status' => 'invalid'],
        ] as $invalid) {
            try {
                DB::table('assets')->where('id', $ownAsset->id)->update($invalid);
                $this->fail('MySQL accepted an invalid relationship or status.');
            } catch (QueryException $failure) {
                $this->addToAssertionCount(1);
            }
        }
        try {
            DB::table('assets')->insert(collect($ownAsset->fresh()->getRawOriginal())->except('id')->all());
            $this->fail('MySQL accepted a duplicate internal code.');
        } catch (QueryException $failure) {
            $this->assertSame('23000', $failure->getCode());
        }
        $this->actingAs($second->user);
        $this->get('/app/'.$second->tenant->slug.'/assets/'.$asset->id)->assertNotFound();
        $this->get('/app/'.$second->tenant->slug.'/assets/'.$asset->id.'/edit')->assertNotFound();
        $this->get('/app/'.$second->tenant->slug.'/assets/'.$asset->id.'/specifications')->assertNotFound();
        $unauthorized = TenantMembership::factory()->for($second->tenant)->create();
        $this->activate($unauthorized);
        $this->assertDenied(fn () => $save->execute($unauthorized->user, null, $ownData));
        $this->assertDenied(fn () => $save->saveSpecifications($unauthorized->user, $ownAsset, $ownAsset->asset_type_version_id, [], []));
        $this->actingAs($unauthorized->user);
        $this->get('/app/'.$second->tenant->slug.'/assets')->assertForbidden();
        $this->get('/app/'.$second->tenant->slug.'/assets/'.$ownAsset->id.'/specifications')->assertForbidden();
    }

    public function test_authorized_technician_can_change_type_explicitly_with_historical_audit(): void
    {
        $manager = $this->manager();
        $customer = $this->customer($manager);
        $oldType = $this->type($manager, [['label' => 'Faixa histórica', 'type' => 'decimal', 'required' => true]]);
        $newType = $this->type($manager);
        $key = $oldType->currentVersion->schema['fields'][0]['key'];
        $technician = TenantMembership::factory()->for($manager->tenant)->create();
        $this->activate($technician);
        $this->roleFor($technician, PermissionKey::AssetsManage);
        $this->actingAs($technician->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($technician->tenant);
        $save = app(SaveAsset::class);
        $asset = $save->execute($technician->user, null, $this->data($customer, $oldType, [$key => '3.000']));
        $this->get('/app/'.$manager->tenant->slug.'/assets/create')->assertOk();
        $this->get('/app/'.$manager->tenant->slug.'/settings/asset-types')->assertForbidden();
        $this->activate($technician);
        $this->invalid(fn () => $save->execute($technician->user, $asset, $this->data($customer, $newType)), 'confirm_type_change');
        $updated = $save->execute($technician->user, $asset, $this->data($customer, $newType) + ['confirm_type_change' => true]);
        $this->assertSame($newType->current_version_id, $updated->asset_type_version_id);
        $this->assertSame($asset->internal_code, $updated->internal_code);
        $log = ActivityLog::query()->where('tenant_id', $manager->tenant_id)->where('subject_type', 'asset')->where('subject_id', $asset->id)->where('action', 'asset.updated')->sole();
        $this->assertSame($oldType->current_version_id, $log->before_data['asset_type_version_id']);
        $this->assertSame('3.000', $log->before_data['specifications'][$key]);
    }

    public function test_basic_registration_is_independent_of_the_schema_required_fields(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $type = $this->type($member, [
            ['label' => 'Faixa', 'type' => 'decimal', 'required' => true],
            ['label' => 'Resolução', 'type' => 'decimal', 'required' => true],
        ]);
        $old = $type->currentVersion;
        [$key, $unchanged] = array_column($old->schema['fields'], 'key');
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $page = Livewire::test(CreateAsset::class)
            ->set('data.customer_id', $customer->id)->set('data.asset_type_id', $type->id)
            ->fillForm(['name' => 'Dados preenchidos'])
            ->assertFormFieldDoesNotExist('specifications.'.$key);

        // A new identification can safely use the latest schema because no technical values were collected.
        $fields = $old->schema['fields'];
        $fields[0]['label'] = 'Faixa nominal';
        $updated = app(SaveAssetType::class)->execute($member->user, $type, [
            'name' => $type->name, 'active' => true, 'fields' => $fields,
        ], $old->id);

        $page->call('create')->assertHasNoFormErrors();
        $asset = Asset::query()->sole();
        $this->assertSame($updated->current_version_id, $asset->asset_type_version_id);
        $this->assertSame([], $asset->specifications);
        $validator = app(SpecificationValidator::class);
        $this->invalid(fn () => $validator->values($updated->currentVersion->schema, []), 'specifications.'.$key);

        Livewire::test(EditAssetSpecifications::class, ['record' => $asset->id])
            ->assertFormFieldDoesNotExist('customer_id')
            ->assertFormFieldExists('specifications.'.$key)
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame([], $asset->fresh()->specifications);
        Livewire::test(EditAssetSpecifications::class, ['record' => $asset->id])
            ->fillForm(['specifications' => [$key => 'inválido']])
            ->call('save')->assertHasFormErrors(['specifications.'.$key])
            ->fillForm(['specifications' => [$key => '12.345']])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame([$key => '12.345'], $asset->fresh()->specifications);
        $this->invalid(fn () => app(SaveAsset::class)->execute($member->user, $asset, [
            'customer_id' => $customer->id, 'asset_type_id' => $type->id, 'specifications' => [],
        ]), 'asset_type_version_id');
        $this->assertSame([$key => '12.345'], $asset->fresh()->specifications);
        $this->invalid(fn () => $validator->values($updated->currentVersion->schema, [$key => '12.345']), 'specifications.'.$unchanged);

        // A later schema change may not reinterpret or erase the saved specifications.
        $fields = array_slice($updated->currentVersion->schema['fields'], 1);
        app(SaveAssetType::class)->execute($member->user, $updated, [
            'name' => $type->name, 'active' => true, 'fields' => $fields,
        ], $updated->current_version_id);
        Livewire::test(EditAsset::class, ['record' => $asset->id])
            ->assertFormFieldDoesNotExist('specifications.'.$key)
            ->fillForm(['name' => 'Identificação atualizada'])->call('save')->assertHasNoFormErrors();
        $this->assertSame($updated->current_version_id, $asset->fresh()->asset_type_version_id);
        $this->assertSame([$key => '12.345'], $asset->fresh()->specifications);
        Livewire::test(EditAssetSpecifications::class, ['record' => $asset->id])
            ->assertFormFieldExists('specifications.'.$key)
            ->assertSet('data.specifications.'.$key, '12.345')
            ->fillForm(['specifications' => [$unchanged => '0.001']])->call('save')->assertHasNoFormErrors();
        $this->assertSame('12.345', $asset->fresh()->specifications[$key]);
        $this->assertSame('0.001', $asset->fresh()->specifications[$unchanged]);
        $this->assertDatabaseHas('activity_logs', ['subject_id' => $asset->id, 'subject_type' => 'asset', 'action' => 'asset.specifications_updated']);
    }

    public function test_technical_form_rejects_concurrent_value_and_type_changes_preserving_input(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $type = $this->type($member, [['label' => 'Faixa', 'type' => 'decimal', 'required' => true]]);
        $key = $type->currentVersion->schema['fields'][0]['key'];
        $save = app(SaveAsset::class);
        $asset = $save->execute($member->user, null, [
            'customer_id' => $customer->id, 'asset_type_id' => $type->id, 'status' => 'active',
        ]);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $stale = Livewire::test(EditAssetSpecifications::class, ['record' => $asset->id])
            ->fillForm(['specifications' => [$key => '12.345']]);
        $save->saveSpecifications($member->user, $asset, $asset->asset_type_version_id, [], [$key => '23.456']);
        $stale->call('save')->assertHasErrors(['data.specifications'])
            ->assertSet('data.specifications.'.$key, '12.345');
        $this->assertSame([$key => '23.456'], $asset->fresh()->specifications);

        $staleType = Livewire::test(EditAssetSpecifications::class, ['record' => $asset->id])
            ->fillForm(['specifications' => [$key => '34.567']]);
        $newType = $this->type($member);
        $save->execute($member->user, $asset, [
            'customer_id' => $customer->id, 'asset_type_id' => $newType->id, 'confirm_type_change' => true,
        ]);
        $staleType->call('save')->assertHasErrors(['data.specifications'])
            ->assertSet('data.specifications.'.$key, '34.567');
        $this->assertSame([], $asset->fresh()->specifications);
        $this->assertSame($newType->current_version_id, $asset->fresh()->asset_type_version_id);
    }

    public function test_http_livewire_creates_basic_asset_with_filament_tenancy_observer(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $type = $this->type($member, $this->fields());
        $html = $this->actingAs($member->user)
            ->get('/app/'.$member->tenant->slug.'/assets/create?customer='.$customer->id)->assertOk()->getContent();

        $document = new DOMDocument;
        @$document->loadHTML($html);
        $snapshot = null;
        foreach ((new DOMXPath($document))->query('//*[@*[name()="wire:snapshot"]]') as $node) {
            $candidate = $node->getAttribute('wire:snapshot');
            $memo = json_decode($candidate, true)['memo'];
            if (str_contains(strtolower(str_replace('-', '', $memo['name'] ?? '')), 'createasset')) {
                $snapshot = $candidate;
                break;
            }
        }
        $this->assertNotNull($snapshot);
        $this->withHeader('X-Livewire', 'true')->postJson(app('livewire')->getUpdateUri(), [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => ['data.asset_type_id' => (string) $type->id, 'data.name' => 'Equipamento HTTP'],
                'calls' => [['path' => '', 'method' => 'create', 'params' => []]],
            ]],
        ])->assertOk();

        $this->activate($member);
        $asset = Asset::query()->sole();
        $this->assertSame($member->tenant_id, $asset->tenant_id);
        $this->assertSame($type->current_version_id, $asset->asset_type_version_id);
        $this->assertSame([], $asset->specifications);
        $this->assertSame('Equipamento HTTP', $asset->name);
    }

    public function test_filament_dynamic_create_duplicate_warning_edit_detail_and_customer_context(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $type = $this->type($member, $this->fields());
        $keys = array_column($type->currentVersion->schema['fields'], 'key');
        $values = array_combine($keys, ['Exemplo', '10', '0.000000000000000001', '0', '2026-12-17', 'B']);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        Livewire::withQueryParams(['customer' => $customer->id])->test(CreateAsset::class)
            ->assertSet('data.customer_id', $customer->id)
            ->set('data.asset_type_id', $type->id)
            ->assertFormFieldDoesNotExist('specifications.'.$keys[0])
            ->fillForm(['name' => 'Instrumento XP', 'tag' => 'DEMO'])
            ->call('create')->assertHasNoFormErrors();
        $asset = Asset::query()->sole();
        $this->assertSame([], $asset->specifications);
        Livewire::test(EditAssetSpecifications::class, ['record' => $asset->id])
            ->fillForm(['specifications' => $values])->call('save')->assertHasNoFormErrors();
        $this->assertFalse($asset->fresh()->specifications[$keys[3]]);
        Livewire::test(EditAssetSpecifications::class, ['record' => $asset->id])->assertSet('data.specifications.'.$keys[3], '0');
        Livewire::test(EditAsset::class, ['record' => $asset->id])
            ->assertFormFieldDoesNotExist('specifications.'.$keys[3])
            ->fillForm(['name' => 'Instrumento editado'])->call('save')->assertHasNoFormErrors();
        Livewire::test(ViewAsset::class, ['record' => $asset->id])->assertSee('Instrumento editado')->assertSee('Não')->assertSee('Versão 1');
        Livewire::test(ListAssets::class)->searchTable('DEMO')->assertCanSeeTableRecords([$asset])
            ->callAction(TestAction::make('status_out_of_service')->table($asset))->assertHasNoActionErrors();
        $this->assertSame(AssetStatus::OutOfService, $asset->fresh()->status);
        Livewire::test(ListAssets::class)->filterTable('status', 'out_of_service')->assertCanSeeTableRecords([$asset]);
        Livewire::test(AssetsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->assertCanSeeTableRecords([$asset])->assertSee('Novo equipamento');
        Livewire::test(CreateAsset::class)->set('data.customer_id', $customer->id)->set('data.asset_type_id', $type->id)
            ->fillForm(['tag' => 'DEMO'])
            ->assertSee('Possíveis equipamentos duplicados')->assertSee($asset->internal_code)
            ->call('create')->assertHasFormErrors(['confirm_duplicates'])
            ->fillForm(['confirm_duplicates' => true])->call('create')->assertHasNoFormErrors();
    }
}
