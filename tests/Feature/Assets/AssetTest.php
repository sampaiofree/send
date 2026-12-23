<?php

namespace Tests\Feature\Assets;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Locations\ManageLocationCatalog;
use App\Actions\Registrations\CatalogRegistration;
use App\Actions\Registrations\RegisterFormOption;
use App\Enums\AssetStatus;
use App\Enums\PermissionKey;
use App\Filament\Pages\LocationCatalog;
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
use App\Models\CustomerLocationType;
use App\Models\SectorCatalog;
use App\Models\TenantMembership;
use App\Services\AssetTypes\SpecificationValidator;
use App\Services\Catalog\DuplicateCheck;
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

    private function type(TenantMembership $member, array $fields = [], string $name = 'Instrumento demo'): AssetType
    {
        return app(SaveAssetType::class)->execute($member->user, null, [
            'name' => $name, 'active' => true, 'fields' => $fields,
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

    public function test_asset_drawer_selects_new_customer_type_and_installation_without_losing_input(): void
    {
        $member = $this->manager();
        $this->roleFor($member, PermissionKey::LocationCatalogManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $page = Livewire::test(ListAssets::class)->mountAction('create')
            ->callAction(TestAction::make('registerCustomer')->schemaComponent('customer_id', 'mountedActionSchema0'), ['legal_name' => 'Cliente de teste'])
            ->assertHasNoActionErrors()->assertSet('mountedActions.0.data.customer_id', Customer::sole()->id)
            ->callAction(TestAction::make('registerAssetType')->schemaComponent('asset_type_id', 'mountedActionSchema0'), ['name' => 'Sensor de teste'])
            ->assertHasNoActionErrors()->assertSet('mountedActions.0.data.asset_type_id', AssetType::sole()->id)
            ->fillForm(['tag' => 'T-33'])
            ->mountAction(TestAction::make('registerLocation')->schemaComponent('customer_location_id', 'mountedActionSchema0'))
            ->fillForm(['name' => 'Unidade de teste'])
            ->callAction(TestAction::make('registerLocationType')->schemaComponent('customer_location_type_id', 'mountedActionSchema1'), ['name' => 'Plataforma fictícia'])
            ->assertHasNoActionErrors();
        $type = CustomerLocationType::where('name', 'Plataforma fictícia')->sole();
        $page->assertSet('mountedActions.1.data.customer_location_type_id', $type->id)
            ->callMountedAction()->assertHasNoActionErrors()
            ->assertSet('mountedActions.0.data.customer_location_id', Customer::sole()->locations()->sole()->id)
            ->assertSet('mountedActions.0.data.tag', 'T-33')
            ->callMountedAction()->assertHasNoActionErrors();
        $asset = Asset::sole();
        $this->assertSame(AssetType::sole()->id, $asset->asset_type_id);
        $this->assertSame($type->id, $asset->customer->locations()->sole()->customer_location_type_id);
        $this->assertSame($asset->customer->locations()->sole()->id, $asset->customer_location_id);
    }

    public function test_registering_a_type_requires_both_permissions_and_an_asset_from_the_current_tenant(): void
    {
        $member = $this->manager();
        $asset = app(SaveAsset::class)->execute($member->user, null, $this->data($this->customer($member), $this->type($member)));
        $register = fn ($actor) => app(RegisterFormOption::class)->assetType(
            $actor, new CatalogRegistration(Asset::class, $asset->id), null, ['name' => 'Tipo proibido'],
        );
        foreach ([PermissionKey::AssetsManage, PermissionKey::AssetTypesManage] as $permission) {
            $limited = TenantMembership::factory()->for($member->tenant)->create();
            $this->activate($limited);
            $this->roleFor($limited, $permission);
            $this->assertDenied(fn () => $register($limited->user));
        }
        $foreign = $this->manager();
        $this->assertDenied(fn () => $register($foreign->user));
        $this->assertSame(0, AssetType::count());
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

    public function test_installation_catalog_sectors_and_movements_preserve_existing_links(): void
    {
        $member = $this->manager();
        $this->roleFor($member, PermissionKey::LocationCatalogManage, PermissionKey::SectorCreate);
        $actor = $member->user;
        $manage = app(ManageCustomers::class);
        $catalog = app(ManageLocationCatalog::class);
        $customer = $this->customer($member);
        $vessel = CustomerLocationType::query()->where('code', 'vessel')->sole();
        $custom = $catalog->saveType($actor, null, ['name' => 'Terminal marítimo']);
        $this->assertSame('other', $custom->type->value);
        $first = $manage->saveLocation($actor, $customer, null, ['name' => 'Esmeralda fictícia', 'customer_location_type_id' => $vessel->id, 'imo_number' => '1234567', 'external_code' => 'NAV-01']);
        $second = $manage->saveLocation($actor, $customer, null, ['name' => 'Ônix fictício', 'customer_location_type_id' => $vessel->id]);
        $this->assertNull($first->address);
        $this->assertSame('NAV-01', $first->external_code);
        $rov = $vessel->sectors()->where('name', 'ROV')->sole();
        $this->invalid(fn () => $catalog->saveSector($actor, $vessel->id, null, ['name' => '  rov  ']), 'name');
        $sector = $catalog->saveSector($actor, $vessel->id, null, ['name' => 'Setor fictício']);
        $type = $this->type($member);
        $data = $this->data($customer, $type);
        $save = app(SaveAsset::class);
        $this->invalid(fn () => $save->execute($actor, null, $data + ['sector_catalog_id' => $rov->id]), 'sector_catalog_id');
        $asset = $save->execute($actor, null, $data + ['customer_location_id' => $first->id, 'sector_catalog_id' => $rov->id, 'location_detail' => 'Painel 01']);
        $otherAsset = $save->execute($actor, null, $data + ['customer_location_id' => $second->id, 'sector_catalog_id' => $rov->id]);
        $this->assertNotSame($asset->customer_location_sector_id, $otherAsset->customer_location_sector_id);
        try {
            DB::table('assets')->where('id', $asset->id)->update(['customer_location_sector_id' => $otherAsset->customer_location_sector_id]);
            $this->fail('MySQL accepted an incompatible location sector.');
        } catch (QueryException $failure) {
            $this->assertSame('23000', $failure->getCode());
        }

        $this->invalid(fn () => $save->execute($actor, null, $data + ['customer_location_id' => $second->id, 'customer_location_sector_id' => $asset->customer_location_sector_id]), 'sector_catalog_id');

        $catalog->saveSector($actor, $vessel->id, $rov, ['name' => 'ROV', 'active' => false]);
        $catalog->saveType($actor, $vessel, ['name' => $vessel->name, 'active' => false]);
        $asset = $save->execute($actor, $asset, $data + ['customer_location_id' => $first->id, 'sector_catalog_id' => $rov->id, 'location_detail' => 'Painel 01', 'name' => 'Editado']);
        $this->assertSame('Editado', $asset->name);
        $this->assertCount(0, $asset->locationMovements);
        $this->invalid(fn () => $save->execute($actor, null, $data + ['customer_location_id' => $second->id]), 'customer_location_id');
        $this->invalid(fn () => $manage->saveLocation($actor, $customer, null, ['name' => 'Terceiro navio', 'customer_location_type_id' => $vessel->id]), 'customer_location_type_id');
        $catalog->saveType($actor, $vessel, ['name' => $vessel->name, 'active' => true]);
        $catalog->saveSector($actor, $vessel->id, $rov, ['name' => 'ROV', 'active' => true]);
        $save->move($actor, [$asset->id, $otherAsset->id], ['customer_location_id' => $second->id, 'sector_catalog_id' => $sector->id, 'location_detail' => 'Painel 02', 'movement_reason' => 'Transferência']);
        $movement = $asset->locationMovements()->sole();
        $this->assertSame('Esmeralda fictícia', $movement->previous_location['installation']['name']);
        $this->assertSame('Ônix fictício', $movement->new_location['installation']['name']);
        $this->assertSame('Setor fictício', $movement->new_location['sector']['name']);
        $this->assertSame('Transferência', $movement->reason);
        $this->assertCount(1, $otherAsset->locationMovements()->get());
        $save->move($actor, [$asset->id], ['customer_location_id' => $second->id, 'sector_catalog_id' => $sector->id, 'location_detail' => 'Painel 02']);
        $this->assertCount(1, $asset->locationMovements()->get());
        $this->assertDenied(fn () => $movement->delete());
        $another = $this->customer($member);
        $this->invalid(fn () => $save->move($actor, [$asset->id], ['customer_location_id' => $another->locations()->sole()->id]), 'customer_location_id');

        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        Livewire::test(LocationCatalog::class)->assertSee('Embarcação')
            ->callAction(TestAction::make('create')->table(), data: ['name' => 'Instalação de teste pela interface'])
            ->assertHasNoActionErrors()->assertSee('Instalação de teste pela interface')
            ->callAction(TestAction::make('sectors')->table($vessel))->assertSee('Setor fictício')
            ->callAction(TestAction::make('create')->table(), data: ['name' => 'Setor pela interface'])
            ->assertHasNoActionErrors()->assertSee('Setor pela interface');
        Livewire::test(ViewAsset::class, ['record' => $asset->id])->assertSee('Setor fictício');
        Livewire::test(CreateAsset::class)->set('data.customer_id', $customer->id)->set('data.asset_type_id', $type->id)
            ->set('data.customer_location_id', $first->id)
            ->callAction(TestAction::make('createOption')->schemaComponent('sector_catalog_id'), data: ['name' => 'Sala demo'])
            ->assertHasNoActionErrors()->assertSet('data.sector_catalog_id', fn ($value) => (int) $value === $vessel->sectors()->where('name', 'Sala demo')->sole()->id);
        Livewire::test(ListAssets::class)->assertCanSeeTableRecords([$asset, $otherAsset])
            ->selectTableRecords([$asset, $otherAsset])
            ->callAction(TestAction::make('move')->table()->bulk(), data: ['customer_location_id' => $first->id, 'sector_catalog_id' => $rov->id])
            ->assertHasNoActionErrors();
        $this->assertSame($first->id, $asset->fresh()->customer_location_id);
        $this->assertCount(2, $asset->locationMovements()->get());

        $technician = TenantMembership::factory()->for($member->tenant)->create();
        $this->roleFor($technician, PermissionKey::SectorCreate);
        $this->activate($technician);
        $newSector = $catalog->saveSector($technician->user, $vessel->id, null, ['name' => 'Setor técnico']);
        $this->assertSame('Setor técnico', $newSector->name);
        $this->assertDenied(fn () => $catalog->saveSector($technician->user, $vessel->id, $newSector, ['name' => 'Renomeado']));

        $other = $this->manager();
        $this->assertNull(SectorCatalog::query()->find($sector->id));
        $this->assertNull(CustomerLocationType::query()->find($custom->id));
        $this->assertDenied(fn () => $catalog->saveType($other->user, $custom, ['name' => 'Indevido']));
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

    public function test_similar_models_only_suggest_for_same_customer_and_type_but_formatted_ids_require_review(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $other = $this->customer($member);
        $type = $this->type($member);
        $data = $this->data($customer, $type) + ['manufacturer' => 'Fábrica', 'model' => 'MP-42'];
        $save = app(SaveAsset::class);
        $first = $save->execute($member->user, null, $data + ['tag' => 'MAN-001', 'serial_number' => '02/34']);
        $similar = ['manufacturer' => 'fabrica', 'model' => 'MP42'] + $data;
        $suggestions = DuplicateCheck::suggestions(Asset::class, $similar, null);
        $this->assertFalse($suggestions->sole()['probable']);
        $this->assertSame($first->id, $suggestions->sole()['record']->id);
        $this->assertTrue(DuplicateCheck::suggestions(Asset::class, ['customer_id' => $other->id] + $similar, null)->isEmpty());
        $save->execute($member->user, null, $similar);
        $this->invalid(fn () => $save->execute($member->user, null, ['tag' => 'man001'] + $data), 'confirm_duplicates');
        $this->invalid(fn () => $save->execute($member->user, null, ['serial_number' => '0234'] + $data), 'confirm_duplicates');
        $this->assertSame(2, Asset::count());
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
        $otherType = $this->type($second, name: 'Segundo instrumento');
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
        $newType = $this->type($manager, name: 'Segundo instrumento');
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
        $newType = $this->type($member, name: 'Segundo instrumento');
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

    public function test_basic_drawer_keeps_duplicate_confirmation_and_individual_codes(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $type = $this->type($member, $this->fields());
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $data = ['asset_type_id' => $type->id, 'customer_id' => $customer->id, 'tag' => 'MAN-025'];
        $page = Livewire::test(ListAssets::class)->searchTable('MAN-025')
            ->callAction('create', $data)->assertHasNoActionErrors()->assertSet('mountedActions', [])
            ->mountAction('create')->fillForm($data, 'mountedActionSchema0');
        $this->assertStringContainsString('Possíveis equipamentos duplicados', $page->instance()->mountedActionSchema0->toHtml());
        $page->callMountedAction()->assertHasActionErrors(['confirm_duplicates']);
        $this->assertSame(1, Asset::count());
        $page->set('mountedActions.0.data.confirm_duplicates', true)->callMountedAction()
            ->assertHasNoActionErrors()->assertSet('mountedActions', [])->assertSet('tableSearch', 'MAN-025');
        $this->assertCount(2, Asset::pluck('internal_code')->unique());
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
            ->assertSee('x-send-after="data.asset_type_id"', false)
            ->assertSeeInOrder(['Cliente', 'Tipo de equipamento', 'Código do equipamento no SEND', 'Situação', 'Nome ou descrição'])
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
            ->assertSeeInOrder(['Código do equipamento no SEND', 'Situação', 'Cliente', 'Tipo de equipamento', 'Nome ou descrição'])
            ->assertDontSee('x-send-after=', false)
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
