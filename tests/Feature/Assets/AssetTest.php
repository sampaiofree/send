<?php

namespace Tests\Feature\Assets;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Authorization\SwitchActingMode;
use App\Actions\Certificates\ArchiveRegistration;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\CustomerRequests\RequestRegistration;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Platform\DefineTenantOwner;
use App\Actions\Registrations\CatalogRegistration;
use App\Actions\Registrations\RegisterFormOption;
use App\Actions\ServiceCases\CaseEquipmentRegistration;
use App\Actions\ServiceCases\IdentifyCaseEquipment;
use App\Enums\AssetStatus;
use App\Enums\PermissionKey;
use App\Filament\Resources\AssetResource\Pages\EditAsset;
use App\Filament\Resources\AssetResource\Pages\EditAssetSpecifications;
use App\Filament\Resources\AssetResource\Pages\ListAssets;
use App\Filament\Resources\AssetResource\Pages\ViewAsset;
use App\Filament\Resources\CustomerResource\Pages\ViewCustomer;
use App\Filament\Resources\CustomerResource\RelationManagers\AssetsRelationManager;
use App\Filament\Resources\ServiceCaseResource;
use App\Livewire\ServiceCases\CaseCustody;
use App\Models\ActivityLog;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\ServiceCaseAsset;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\AssetTypes\SpecificationValidator;
use App\Services\Catalog\DuplicateCheck;
use App\Services\CustomerRequests\RequestEquipment;
use App\Services\Tenancy\TenantContext;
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
        $this->roleFor($member, PermissionKey::AssetsManage, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::CertificatesImportExisting);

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

    private function archiveAsset(User $actor, array $data): Asset
    {
        return app(SaveAsset::class)->execute($actor, null, $data, new ArchiveRegistration);
    }

    private function openCase(TenantMembership $member, Customer $customer): ServiceCase
    {
        $this->roleFor($member, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage);
        $member->tenant->service_case_format = ['initial_counter' => 1, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1];
        $member->tenant->save();
        $this->activate($member);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $request = app(ManageCustomerRequests::class)->save($member->user, ['customer_id' => $customer->id, 'items' => []]);

        return ServiceCase::where('customer_request_id', $request->id)->sole();
    }

    private function drawer(ServiceCase $case)
    {
        return Livewire::test(CaseCustody::class, ['caseId' => $case->id])->mountTableAction('addEquipment')
            ->mountAction(TestAction::make('registerAsset')->schemaComponent('asset_id', 'mountedActionSchema0'))
            ->assertMountedActionModalSee('Cadastrar e adicionar ao atendimento');
    }

    public function test_case_drawer_fixes_customer_and_preserves_identification_when_parent_is_discarded(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $case = $this->openCase($member, $customer);
        $this->drawer($case)
            ->assertMountedActionModalDontSee('Cadastrar novo cliente')
            ->callAction(TestAction::make('registerAssetType')->schemaComponent('asset_type_id', 'mountedActionSchema1'), [
                'name' => 'Sensor de teste',
                'fields' => [['label' => 'À prova de água', 'type' => 'boolean', 'required' => true]],
            ])
            ->assertHasNoActionErrors()->assertSet('mountedActions.1.data.asset_type_id', AssetType::sole()->id)
            ->fillForm(['tag' => 'T-33'])
            ->mountAction(TestAction::make('registerLocation')->schemaComponent('customer_location_id', 'mountedActionSchema1'))
            ->assertMountedActionModalDontSee('Cadastrar tipo de instalação')
            ->fillForm(['name' => 'Unidade de teste', 'type_name' => 'Plataforma fictícia'])
            ->callMountedAction()->assertHasNoActionErrors()
            ->assertSet('mountedActions.1.data.tag', 'T-33')
            ->assertMountedActionModalSee('Complemento da localização')
            ->assertMountedActionModalDontSee('Cadastrar setor')
            ->fillForm(['location_detail' => 'Convés, painel 3'])
            ->callMountedAction()->assertHasNoActionErrors()->unmountAction()->assertSee('T-33');
        $asset = Asset::sole();
        $this->assertSame($customer->id, $asset->customer_id);
        $this->assertSame(AssetType::sole()->id, $asset->asset_type_id);
        $this->assertTrue($asset->schemaVersion->schema['fields'][0]['required']);
        $this->assertSame('Plataforma fictícia', $asset->location->type_name);
        $this->assertSame('Convés, painel 3', $asset->location_detail);
        $this->assertDatabaseHas('service_case_assets', ['service_case_id' => $case->id, 'asset_id' => $asset->id,
            'customer_id' => $customer->id, 'recorded_by_membership_id' => $member->id]);
        $this->assertSame(0, $case->customerRequest->custodyEvents()->count());
        $this->assertSame(0, $case->customerRequest->items()->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'service_case.equipment_identified', 'subject_id' => $case->id]);
    }

    public function test_registering_a_type_requires_both_permissions_and_an_asset_from_the_current_tenant(): void
    {
        $member = $this->manager();
        $asset = $this->archiveAsset($member->user, $this->data($this->customer($member), $this->type($member)));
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

    public function test_location_and_free_text_movements_preserve_history_and_customer_boundaries(): void
    {
        $member = $this->manager();
        $actor = $member->user;
        $manage = app(ManageCustomers::class);
        $customer = $this->customer($member);
        $first = $manage->saveLocation($actor, $customer, null, ['name' => 'Esmeralda fictícia', 'type_name' => 'Embarcação']);
        $second = $manage->saveLocation($actor, $customer, null, ['name' => 'Terminal fictício', 'type_name' => 'Base de apoio']);
        $data = $this->data($customer, $this->type($member));
        $save = app(SaveAsset::class);
        $origin = ['customer_location_id' => $first->id, 'location_detail' => 'ROV – Painel 01'];
        $asset = $this->archiveAsset($actor, $data + $origin);
        $otherAsset = $this->archiveAsset($actor, $data + ['location_detail' => 'Sem unidade']);
        $this->assertNull($otherAsset->customer_location_id);
        $this->assertSame('Sem unidade', $otherAsset->location_detail);
        $this->invalid(fn () => $this->archiveAsset($actor, $data + ['location_detail' => str_repeat('á', 513)]), 'location_detail');
        $this->invalid(fn () => $this->archiveAsset($actor, $data + $origin + ['sector_catalog_id' => 5]), 'sector_catalog_id');

        $manage->changeStatus($actor, $customer, false, $first);
        $asset = $save->execute($actor, $asset, $data + $origin + ['name' => 'Editado']);
        $this->assertSame('Editado', $asset->name);
        $this->assertCount(0, $asset->locationMovements);
        $this->invalid(fn () => $this->archiveAsset($actor, $data + $origin), 'customer_location_id');
        $this->invalid(fn () => $save->move($actor, [$otherAsset->id], $origin), 'customer_location_id');

        $destination = ['customer_location_id' => $second->id, 'location_detail' => 'Oficina – Painel 02'];
        $save->move($actor, [$asset->id, $otherAsset->id], $destination + ['movement_reason' => 'Transferência']);
        $movement = $asset->locationMovements()->sole();
        $this->assertSame('Esmeralda fictícia', $movement->previous_location['installation']['name']);
        $this->assertSame('ROV – Painel 01', $movement->previous_location['location_detail']);
        $this->assertSame('Base de apoio', $movement->new_location['installation']['type_name']);
        $this->assertSame('Oficina – Painel 02', $movement->new_location['location_detail']);
        $this->assertSame('Transferência', $movement->reason);
        $this->assertCount(1, $otherAsset->locationMovements()->get());
        $save->move($actor, [$asset->id], $destination);
        $this->assertCount(1, $asset->locationMovements()->get());
        $this->assertDenied(fn () => $movement->delete());
        $another = $this->customer($member);
        $this->invalid(fn () => $save->move($actor, [$asset->id], ['customer_location_id' => $another->locations()->sole()->id]), 'customer_location_id');

        $foreign = $this->manager();
        $foreignLocation = $this->customer($foreign)->locations()->sole();
        $this->activate($member);
        $this->invalid(fn () => $save->move($actor, [$asset->id], ['customer_location_id' => $foreignLocation->id]), 'customer_location_id');
        $this->assertSame($second->id, $asset->fresh()->customer_location_id);
    }

    public function test_equipment_search_and_bulk_move_use_the_free_location_detail(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $location = $customer->locations()->sole();
        $data = $this->data($customer, $this->type($member));
        $asset = $this->archiveAsset($member->user, $data + ['customer_location_id' => $location->id, 'location_detail' => 'Oficina central']);
        $otherAsset = $this->archiveAsset($member->user, $data);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        Livewire::test(ViewAsset::class, ['record' => $asset->id])->assertSee('Oficina central');
        Livewire::test(EditAsset::class, ['record' => $asset->id])
            ->assertFormFieldDoesNotExist('sector_catalog_id')
            ->assertSet('data.location_detail', 'Oficina central')
            ->fillForm(['location_detail' => 'Bancada 05'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Bancada 05', $asset->locationMovements()->sole()->new_location['location_detail']);
        Livewire::test(ListAssets::class)
            ->searchTable('Bancada')->assertCanSeeTableRecords([$asset])->assertCanNotSeeTableRecords([$otherAsset])
            ->searchTable('Instalação demo')->assertCanSeeTableRecords([$asset])->assertCanNotSeeTableRecords([$otherAsset])
            ->searchTable('')->selectTableRecords([$asset, $otherAsset])
            ->callAction(TestAction::make('move')->table()->bulk(), data: ['customer_location_id' => $location->id, 'location_detail' => 'Sala de controle'])
            ->assertHasNoActionErrors();
        $this->assertSame($location->id, $otherAsset->fresh()->customer_location_id);
        $this->assertSame('Sala de controle', $asset->fresh()->location_detail);
        $this->assertCount(2, $asset->locationMovements()->get());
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
            $this->invalid(fn () => $this->archiveAsset($member->user, array_replace($data, ['specifications' => $bad])), 'specifications.'.$keys[$index]);
        }
        $asset = $this->archiveAsset($member->user, $data + ['internal_code' => 'FORGED', 'tenant_id' => 999]);
        $this->assertSame('EQP-000001', $asset->internal_code);
        $this->assertCount(count($values), $asset->fresh()->specifications);
        $this->assertSame($values, array_replace($values, $asset->fresh()->specifications));
        $this->assertNull($asset->tag);
        $this->assertNull($asset->serial_number);
        $this->assertSame('EQP-000002', $this->archiveAsset($member->user, $data)->internal_code);
        $oldVersion = $type->currentVersion;
        $type = app(SaveAssetType::class)->execute($member->user, $type, [
            'name' => 'Instrumento demo', 'active' => true, 'fields' => array_slice($oldVersion->schema['fields'], 1),
        ], $oldVersion->id);
        $this->invalid(fn () => $this->archiveAsset($member->user, $data), 'asset_type_id');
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
        $first = $this->archiveAsset($member->user, $data + ['tag' => 'MAN-001', 'serial_number' => '02/34']);
        $similar = ['manufacturer' => 'fabrica', 'model' => 'MP42'] + $data;
        $suggestions = DuplicateCheck::suggestions(Asset::class, $similar, null);
        $this->assertFalse($suggestions->sole()['probable']);
        $this->assertSame($first->id, $suggestions->sole()['record']->id);
        $this->assertTrue(DuplicateCheck::suggestions(Asset::class, ['customer_id' => $other->id] + $similar, null)->isEmpty());
        $this->archiveAsset($member->user, $similar);
        $this->invalid(fn () => $this->archiveAsset($member->user, ['tag' => 'man001'] + $data), 'confirm_duplicates');
        $this->invalid(fn () => $this->archiveAsset($member->user, ['serial_number' => '0234'] + $data), 'confirm_duplicates');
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
        $first = $this->archiveAsset($member->user, $data);
        $this->invalid(fn () => $this->archiveAsset($member->user, array_replace($data, ['tag' => null])), 'confirm_duplicates');
        $this->invalid(fn () => $this->archiveAsset($member->user, array_replace($data, ['serial_number' => null])), 'confirm_duplicates');
        $second = $this->archiveAsset($member->user, $data + ['confirm_duplicates' => true]);
        $this->assertNotSame($first->internal_code, $second->internal_code);
        $this->assertCount(1, Asset::query()->possibleDuplicates($customer->id, 'TAG-01', 'S-01', $first->id)->get());
        $this->archiveAsset($member->user, array_replace($data, ['customer_id' => $otherCustomer->id]));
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
        $asset = $this->archiveAsset($member->user, $data);
        $manage = app(ManageCustomers::class);
        $manage->changeStatus($member->user, $customer, false, $location);
        $this->invalid(fn () => $this->archiveAsset($member->user, $data), 'customer_location_id');
        app(SaveAssetType::class)->execute($member->user, $type, ['name' => $type->name, 'active' => false, 'fields' => []], $type->current_version_id);
        $this->invalid(fn () => $this->archiveAsset($member->user, array_replace($data, ['customer_location_id' => null])), 'asset_type_id');
        $manage->changeStatus($member->user, $customer, false);
        $this->invalid(fn () => $this->archiveAsset($member->user, $data), 'customer_id');
        $asset = $save->execute($member->user, $asset, array_replace($data, ['status' => 'out_of_service']));
        $this->assertSame(AssetStatus::OutOfService, $asset->status);
        $this->assertSame($location->id, $asset->customer_location_id);
    }

    public function test_tenant_policy_and_mysql_constraints(): void
    {
        $first = $this->manager();
        $customer = $this->customer($first);
        $type = $this->type($first);
        $asset = $this->archiveAsset($first->user, $this->data($customer, $type));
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
        $this->invalid(fn () => $this->archiveAsset($second->user, array_replace($ownData, ['customer_id' => $customer->id])), 'customer_id');
        $this->invalid(fn () => $this->archiveAsset($second->user, $ownData + ['customer_location_id' => $another->locations()->sole()->id]), 'customer_location_id');
        $this->invalid(fn () => $this->archiveAsset($second->user, array_replace($ownData, ['asset_type_version_id' => $otherType->current_version_id])), 'asset_type_id');
        $ownAsset = $this->archiveAsset($second->user, $ownData);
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
        $this->assertDenied(fn () => $this->archiveAsset($unauthorized->user, $ownData));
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
        $asset = $this->archiveAsset($manager->user, $this->data($customer, $oldType, [$key => '3.000']));
        $technician = TenantMembership::factory()->for($manager->tenant)->create();
        $this->activate($technician);
        $this->roleFor($technician, PermissionKey::AssetsManage);
        $this->actingAs($technician->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($technician->tenant);
        $save = app(SaveAsset::class);
        $this->get('/app/'.$manager->tenant->slug.'/assets/create')->assertNotFound();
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

    public function test_confirming_a_new_type_only_discards_the_previous_technical_values(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $case = $this->openCase($member, $customer);
        $first = $this->type($member, [['label' => 'Capacidade', 'type' => 'integer', 'required' => false]]);
        $oldKey = $first->currentVersion->schema['fields'][0]['key'];
        $path = 'mountedActions.1.data';
        $drawer = $this->drawer($case)
            ->assertSet("$path.asset_type_id", $first->id)
            ->assertSet("$path.asset_type_version_id", $first->current_version_id)
            ->assertMountedActionModalSee('Capacidade')
            ->set("$path.specifications.$oldKey", '0')
            ->set("$path.tag", 'MED-15');
        $second = $this->type($member, [['label' => 'Sonda', 'type' => 'string', 'required' => false]], 'Termômetro');
        $newKey = $second->currentVersion->schema['fields'][0]['key'];
        $drawer->set("$path.asset_type_id", $second->id)
            ->assertSet("$path.specifications.$oldKey", '0')
            ->set("$path.discard_specifications", true)
            ->assertSet("$path.asset_type_version_id", $second->current_version_id)
            ->assertMountedActionModalDontSee('Capacidade')->assertMountedActionModalSee('Sonda')
            ->assertSet("$path.tag", 'MED-15')
            ->set("$path.specifications.$newKey", 'PT100')
            ->callMountedAction()->assertHasNoActionErrors();
        $asset = Asset::sole();
        $this->assertSame([$newKey => 'PT100'], $asset->specifications);
        $this->assertSame('MED-15', $asset->tag);
    }

    public function test_case_registration_keeps_partial_specifications_and_suggests_them_independently_in_the_request(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $case = $this->openCase($member, $customer);
        $type = $this->type($member, $this->fields());
        [$text, $integer, $decimal, $boolean] = array_column($type->currentVersion->schema['fields'], 'key');
        $input = $this->data($customer, $type, [$text => '', $integer => '0', $decimal => '12,500', $boolean => '0']);
        $register = app(RegisterFormOption::class);
        $request = $case->customerRequest;
        $asset = $register->asset($member->user, new RequestRegistration($request), $customer->id, null, $input)->fresh();
        $this->assertSame($type->current_version_id, $asset->asset_type_version_id);
        $this->assertSame($asset->id, ServiceCaseAsset::sole()->asset_id);
        $this->assertCount(3, $asset->specifications);
        $this->assertSame('0', $asset->specifications[$integer]);
        $this->assertSame('12.500', $asset->specifications[$decimal]);
        $this->invalid(fn () => app(SpecificationValidator::class)->values(
            $type->currentVersion->schema, [$decimal => '12,500'], requireComplete: false,
        ), "specifications.$decimal");
        $this->assertFalse($asset->specifications[$boolean]);
        [$values, $confirm] = app(RequestEquipment::class)->suggestions($type->currentVersion, $asset);
        $this->assertSame([], $confirm);
        $this->assertEquals($asset->specifications, $values);
        $values[$decimal] = '13,5';
        $saved = app(ManageCustomerRequests::class)->save($member->user, ['customer_id' => $customer->id, 'items' => [[
            'description' => 'Conferir pressão', 'quantity' => 1, 'asset_id' => $asset->id,
            'asset_type_version_id' => $type->current_version_id, 'equipment_data' => $values,
        ]]], $request, $request->version);
        $this->assertSame('13.5', $saved->items->sole()->equipment_data[$decimal]);
        $this->assertSame($asset->specifications, $asset->fresh()->specifications);

        $archived = $register->asset($member->user, new ArchiveRegistration, $customer->id, null, $input);
        $this->assertSame([], $archived->specifications);
        $this->assertSame(1, ServiceCaseAsset::count());
    }

    public function test_invalid_case_specifications_or_stale_version_do_not_create_or_identify_an_asset(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $case = $this->openCase($member, $customer);
        $type = $this->type($member, $this->fields());
        $fields = $type->currentVersion->schema['fields'];
        $key = $fields[2]['key'];
        $input = $this->data($customer, $type, [$key => '10']);
        $register = fn (array $data, ?int $service = null) => app(RegisterFormOption::class)->asset(
            $member->user, new RequestRegistration($case->customerRequest), $customer->id, $service, $data,
        );
        $this->invalid(fn () => $register(['specifications' => ['unknown' => 10]] + $input), 'specifications.unknown');
        $this->invalid(fn () => $register(['specifications' => [$key => '1,2,3']] + $input), 'specifications.'.$key);
        $this->invalid(fn () => $register(['asset_type_version_id' => null] + $input), 'asset_type_version_id');
        $service = Service::factory()->create(['active' => true, 'compatibility_mode' => 'specific']);
        $other = $this->type($member, [], 'Outro tipo');
        $service->assetTypeLinks()->create(['asset_type_id' => $other->id]);
        $this->invalid(fn () => $register($input, $service->id), 'asset_type_id');
        $this->invalid(fn () => $register(['asset_type_version_id' => $other->current_version_id] + $input), 'asset_type_id');
        $fields[2]['unit'] = 'psi';
        app(SaveAssetType::class)->execute($member->user, $type, [
            'name' => $type->name, 'active' => true, 'fields' => $fields,
        ], $type->current_version_id);
        $this->invalid(fn () => $register($input), 'asset_type_id');
        unset($input['specifications']);
        $this->invalid(fn () => $register($input), 'asset_type_id');
        $this->assertSame(0, Asset::count());
        $this->assertSame(0, ServiceCaseAsset::count());
        $this->assertSame(1, $member->tenant->fresh()->next_asset_number);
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
        $page = $this->drawer($this->openCase($member, $customer))
            ->fillForm(['asset_type_id' => $type->id, 'name' => 'Dados preenchidos'])
            ->assertMountedActionModalSee('Especificações técnicas');

        // A new identification can safely use the latest schema because no technical values were collected.
        $fields = $old->schema['fields'];
        $fields[0]['label'] = 'Faixa nominal';
        $updated = app(SaveAssetType::class)->execute($member->user, $type, [
            'name' => $type->name, 'active' => true, 'fields' => $fields,
        ], $old->id);

        $page->callMountedAction()->assertHasNoActionErrors();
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
            ->assertFormFieldExists('specifications.'.$key)
            ->assertSet('data.specifications.'.$key, '12.345')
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

    public function test_case_equipment_editor_saves_both_sections_atomically_and_rechecks_the_original_version(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $type = $this->type($member, [['label' => 'Faixa de medição', 'type' => 'range', 'required' => true, 'unit' => '°C']]);
        $key = $type->currentVersion->schema['fields'][0]['key'];
        $case = $this->openCase($member, $customer);
        $asset = $this->archiveAsset($member->user, $this->data($customer, $type, [$key => ['from' => '-50', 'to' => '300']]));
        $edit = fn () => Livewire::withQueryParams(['atendimento' => $case->id])->test(EditAsset::class, ['record' => $asset->id]);
        $edit()->assertNotFound();
        app(IdentifyCaseEquipment::class)->execute($member->user, $case, [$asset->id]);
        $stale = $edit()->set('data.name', 'Edição antiga');
        $page = $edit()->assertFormFieldIsDisabled('customer_id')->assertFormFieldIsDisabled('asset_type_id')
            ->assertSet("data.specifications.$key.from", '-50')->assertSee('cadastro permanente')
            ->set('data.name', 'Termômetro digital')->set('data.manufacturer', 'Fábrica')
            ->set("data.specifications.$key.to", '-80')->call('save')->assertHasFormErrors(["specifications.$key.to"])
            ->assertSet('data.name', 'Termômetro digital');
        $this->assertNull($asset->fresh()->name);
        $page->set("data.specifications.$key.to", '250,5')->call('save')->assertHasNoFormErrors()
            ->assertRedirect(ServiceCaseResource::itemsUrl($case, 'recebimento'));
        $stale->call('save')->assertHasErrors('data.specifications');
        $this->assertSame('Termômetro digital', $asset->refresh()->name);
        $this->assertSame('Fábrica', $asset->manufacturer);
        $this->assertSame('250.5', $asset->specifications[$key]['to']);
        $other = $this->type($member, [], 'Outro tipo');
        $this->invalid(fn () => app(SaveAsset::class)->updateDetails($member->user, $asset, [
            'customer_id' => $customer->id, 'asset_type_id' => $other->id, 'confirm_type_change' => true,
        ], SaveAsset::fingerprint($asset), $case->id), 'asset_type_id');
        $this->assertSame($type->id, $asset->fresh()->asset_type_id);
    }

    public function test_case_equipment_removal_requires_confirmation_and_keeps_the_asset_available(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $type = $this->type($member);
        $case = $this->openCase($member, $customer);
        $asset = $this->archiveAsset($member->user, $this->data($customer, $type));
        $identify = app(IdentifyCaseEquipment::class);
        $identify->execute($member->user, $case, [$asset->id]);
        $table = fn () => Livewire::test(CaseCustody::class, ['caseId' => $case->id]);
        $table()->assertSee('Editar equipamento')->assertTableActionDoesNotExist('specifications', null, $asset->id)
            ->mountTableAction('removeEquipment', $asset->id)->assertMountedActionModalSee($asset->internal_code)
            ->call('unmountAction')->assertCountTableRecords(1);
        $table()->callTableAction('removeEquipment', $asset->id)->assertHasNoActionErrors()
            ->assertDispatched('case-items-saved')->assertCountTableRecords(0);
        $this->assertNotNull($asset->fresh());
        $this->assertNotNull(ServiceCaseAsset::sole()->removed_at);
        $identify->execute($member->user, $case, [$asset->id]);
        $table()->assertCountTableRecords(1);
        $this->assertSame(2, ServiceCaseAsset::count());
        $this->assertSame(1, ServiceCaseAsset::active()->count());
        $this->get(ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'historico']))
            ->assertOk()->assertSee('Equipamento removido do atendimento')->assertSee($asset->internal_code.' · Sem serviços vinculados');
    }

    public function test_numeric_range_can_be_reopened_and_only_real_changes_are_audited(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $type = $this->type($member, [['label' => 'Faixa de medição', 'type' => 'range', 'unit' => '°C', 'required' => true]]);
        $key = $type->currentVersion->schema['fields'][0]['key'];
        $asset = $this->archiveAsset($member->user, [
            'customer_id' => $customer->id, 'asset_type_id' => $type->id, 'status' => 'active',
        ]);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $edit = fn () => Livewire::test(EditAssetSpecifications::class, ['record' => $asset->id]);
        $edit()->set("data.specifications.$key.from", '-50,5')->set("data.specifications.$key.to", '-60')
            ->call('save')->assertHasFormErrors(["specifications.$key.to"])
            ->assertSet("data.specifications.$key.from", '-50,5')
            ->set("data.specifications.$key.to", '300')->call('save')->assertHasNoFormErrors();
        $edit()->assertSet("data.specifications.$key.from", '-50.5')->assertSet("data.specifications.$key.to", '300')
            ->call('save')->assertHasNoFormErrors();
        Livewire::test(ViewAsset::class, ['record' => $asset->id])->assertSee('-50,5 a 300 °C');
        $this->assertSame(1, ActivityLog::query()->where([
            'subject_id' => $asset->id, 'subject_type' => 'asset', 'action' => 'asset.specifications_updated',
        ])->count());
        $edit()->set("data.specifications.$key.from", '')->set("data.specifications.$key.to", '')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame([], $asset->fresh()->specifications);
    }

    public function test_technical_form_rejects_concurrent_value_and_type_changes_preserving_input(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $type = $this->type($member, [['label' => 'Faixa', 'type' => 'decimal', 'required' => true]]);
        $key = $type->currentVersion->schema['fields'][0]['key'];
        $save = app(SaveAsset::class);
        $asset = $this->archiveAsset($member->user, [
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

    public function test_standalone_creation_is_denied_including_direct_url_and_forged_case_data(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $type = $this->type($member);
        $case = $this->openCase($member, $customer);
        $actor = $member->user;
        $data = $this->data($customer, $type) + ['service_case_id' => $case->id];
        $this->assertFalse($actor->can('create', Asset::class));
        $this->assertDenied(fn () => app(SaveAsset::class)->execute($actor, null, $data));
        $this->assertDenied(fn () => app(RegisterFormOption::class)->asset($actor, new RequestRegistration(null), $customer->id, null, $data));
        Livewire::test(ListAssets::class)->assertActionDoesNotExist('create')->assertDontSee('Novo equipamento');
        $this->assertSame(0, Asset::count());
        $this->get('/app/'.$member->tenant->slug.'/assets/create?customer='.$customer->id)->assertNotFound();
    }

    public function test_owner_requires_a_valid_origin_and_the_current_profile_on_each_save(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $type = $this->type($member);
        $case = $this->openCase($member, $customer);
        $context = app(TenantContext::class);
        $context->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $member->tenant, $member->id, 'Empresa de teste', 'password');
        $this->activate($member->refresh());
        $actor = $member->user;
        $origin = new CaseEquipmentRegistration($case);
        $data = $this->data($customer, $type);
        $save = app(SaveAsset::class);
        $this->assertDenied(fn () => $save->execute($actor, null, $data));
        $asset = $save->execute($actor, null, $data, $origin);
        $this->assertSame($asset->id, ServiceCaseAsset::sole()->asset_id);
        $role = $this->roleWith([PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage]);
        app(SwitchActingMode::class)->execute($actor, $role->id, $context->modeStamp());
        $this->assertTrue($actor->can('update', $case->customerRequest));
        $this->assertDenied(fn () => $save->execute($actor, null, $data, $origin));
        $this->assertSame(1, Asset::count());
    }

    public function test_cancelled_request_retains_origin_and_the_asset_can_be_used_again(): void
    {
        $member = $this->manager();
        $this->roleFor($member, PermissionKey::CustomerRequestsCancel);
        $customer = $this->customer($member);
        $type = $this->type($member);
        $case = $this->openCase($member, $customer);
        $origin = new RequestRegistration($case->customerRequest);
        $register = fn () => app(RegisterFormOption::class)->asset($member->user, $origin, $customer->id, null, [
            'asset_type_id' => $type->id,
        ]);
        $asset = $register();
        $requests = app(ManageCustomerRequests::class);
        $requests->cancel($member->user, $case->customerRequest, 1, 'Atendimento cancelado pelo cliente');
        $this->assertDenied($register);
        $next = $requests->save($member->user, ['customer_id' => $customer->id, 'items' => []]);
        $second = ServiceCase::where('customer_request_id', $next->id)->sole();
        app(IdentifyCaseEquipment::class)->execute($member->user, $second, [$asset->id]);
        $this->assertSame(1, $customer->assets()->count());
        $this->assertEqualsCanonicalizing([$case->id, $second->id], ServiceCaseAsset::where('asset_id', $asset->id)->pluck('service_case_id')->all());
    }

    public function test_case_creation_is_atomic_and_rechecks_customer_access_and_closed_cases(): void
    {
        $member = $this->manager();
        $customer = $this->customer($member);
        $other = $this->customer($member);
        $type = $this->type($member, $this->fields());
        $data = $this->data($customer, $type, [$type->currentVersion->schema['fields'][3]['key'] => false]);
        $case = $this->openCase($member, $customer);
        $origin = new CaseEquipmentRegistration($case);
        $actor = $member->user;
        $save = app(SaveAsset::class);
        $this->assertDenied(fn () => $save->execute($actor, null, ['customer_id' => $other->id] + $data, $origin));
        $this->invalid(fn () => $save->execute($actor, null, ['status' => 'out_of_service'] + $data, $origin), 'asset_ids');
        $this->assertSame(0, Asset::count());
        $this->assertSame(0, ServiceCaseAsset::count());
        $this->assertSame(1, $member->tenant->fresh()->next_asset_number);
        $this->assertFalse(ActivityLog::where('tenant_id', $member->tenant_id)->where('action', 'asset.created')->exists());
        foreach ([PermissionKey::AssetsManage, PermissionKey::CustomerRequestsManage] as $key) {
            $limited = TenantMembership::factory()->for($member->tenant)->create();
            $this->activate($limited);
            $this->roleFor($limited, $key);
            $this->assertDenied(fn () => $save->execute($limited->user, null, $data, $origin));
        }
        $foreign = $this->manager();
        $foreignCustomer = $this->customer($foreign);
        $foreignData = $this->data($foreignCustomer, $this->type($foreign));
        $this->openCase($foreign, $foreignCustomer);
        $this->assertDenied(fn () => $save->execute($foreign->user, null, $foreignData, $origin));
        $this->activate($member);
        DB::table('service_cases')->where('id', $case->id)->update(['legacy_status' => 'cancelled', 'closed_at' => now(), 'closed_by_membership_id' => $member->id, 'closure_reason' => 'Teste']);
        $this->assertDenied(fn () => $save->execute($actor, null, $data, $origin));
        $this->assertSame(0, Asset::count());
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
        $case = $this->openCase($member, $customer);
        $this->drawer($case)->fillForm($data)->callMountedAction()->assertHasNoActionErrors();
        $page = $this->drawer($case)->fillForm($data);
        $this->assertStringContainsString('Possíveis equipamentos duplicados', $page->instance()->mountedActionSchema1->toHtml());
        $page->callMountedAction()->assertHasActionErrors(['confirm_duplicates']);
        $this->assertSame(1, Asset::count());
        $page->set('mountedActions.1.data.confirm_duplicates', true)->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(2, ServiceCaseAsset::count());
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
        $this->drawer($this->openCase($member, $customer))
            ->fillForm(['asset_type_id' => $type->id, 'name' => 'Instrumento XP', 'tag' => 'DEMO'])
            ->callMountedAction()->assertHasNoActionErrors();
        $asset = Asset::query()->sole();
        $this->assertSame([], $asset->specifications);
        Livewire::test(EditAssetSpecifications::class, ['record' => $asset->id])
            ->fillForm(['specifications' => $values])->call('save')->assertHasNoFormErrors();
        $this->assertFalse($asset->fresh()->specifications[$keys[3]]);
        Livewire::test(EditAssetSpecifications::class, ['record' => $asset->id])->assertSet('data.specifications.'.$keys[3], '0');
        Livewire::test(EditAsset::class, ['record' => $asset->id])
            ->assertSeeInOrder(['Código do equipamento no SEND', 'Situação', 'Cliente', 'Tipo de equipamento', 'Nome ou descrição'])
            ->assertDontSee('x-send-after=', false)
            ->assertSet('data.specifications.'.$keys[3], '0')
            ->fillForm(['name' => 'Instrumento editado'])->call('save')->assertHasNoFormErrors();
        Livewire::test(ViewAsset::class, ['record' => $asset->id])->assertSee('Instrumento editado')->assertSee('Não')->assertSee('Versão 1');
        Livewire::test(ListAssets::class)->searchTable('DEMO')->assertCanSeeTableRecords([$asset])
            ->callAction(TestAction::make('status_out_of_service')->table($asset))->assertHasNoActionErrors();
        $this->assertSame(AssetStatus::OutOfService, $asset->fresh()->status);
        Livewire::test(ListAssets::class)->filterTable('status', 'out_of_service')->assertCanSeeTableRecords([$asset]);
        Livewire::test(AssetsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->assertCanSeeTableRecords([$asset])->assertDontSee('Novo equipamento')->assertTableActionDoesNotExist('newAsset');
    }
}
