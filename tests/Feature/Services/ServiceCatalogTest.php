<?php

namespace Tests\Feature\Services;

use App\Actions\Registrations\CatalogRegistration;
use App\Actions\Registrations\RegisterFormOption;
use App\Actions\Services\SaveService;
use App\Actions\Services\SaveServiceCategory;
use App\Enums\PermissionKey;
use App\Enums\ServiceBillingUnit;
use App\Enums\ServiceCompatibility;
use App\Enums\TechnicalClassification;
use App\Filament\Resources\ServiceCategoryResource\Pages\ListServiceCategories;
use App\Filament\Resources\ServiceResource\Pages\ListServices;
use App\Models\AssetType;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\TechnicalAuthorization;
use App\Models\TenantMembership;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Feature\Authorization\AuthorizationTestCase;

class ServiceCatalogTest extends AuthorizationTestCase
{
    private function manager(): TenantMembership
    {
        $member = TenantMembership::factory()->withServiceApproval()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::ServicesManage);

        return $member;
    }

    private function category(TenantMembership $member): ServiceCategory
    {
        return app(SaveServiceCategory::class)->execute($member->user, null, ['name' => 'Calibração', 'active' => true]);
    }

    private function type(): AssetType
    {
        $type = new AssetType(['name' => 'Tipo fictício', 'active' => true]);
        $type->code = 'TYPE-'.Str::uuid();
        $type->save();

        return $type;
    }

    private function data(ServiceCategory $category, array $ids = []): array
    {
        return [
            'name' => 'Serviço de calibração', 'service_category_id' => $category->id,
            'commercial_description' => 'Descrição fictícia', 'billing_unit' => 'unidade',
            'prices' => ['accredited' => '999999999999,99'], 'execution_modes' => 'both',
            'compatibility_mode' => $ids === [] ? 'all' : 'specific', 'asset_type_ids' => $ids,
            'default_classification' => 'accredited', 'requires_asset' => true,
            'requires_document' => true, 'requires_technical_approval' => true, 'active' => true,
            'document_kinds' => ['accredited' => 'certificate', 'non_accredited' => 'certificate', 'not_applicable' => 'report'],
        ];
    }

    public function test_nested_category_can_be_reused_and_duplicate_service_requires_audited_confirmation(): void
    {
        $member = $this->manager();
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $category = $this->category($member);
        $service = app(SaveService::class)->execute($member->user, null, $this->data($category));
        $page = Livewire::test(ListServices::class)->mountAction('create')
            ->fillForm(['name' => 'Calibracao SERVICO'])
            ->mountAction(TestAction::make('registerServiceCategory')->schemaComponent('service_category_id', 'mountedActionSchema0'))
            ->fillForm(['name' => 'CALIBRACAO'])->callMountedAction()->assertHasActionErrors(['confirm_duplicates']);
        $this->assertStringContainsString('Usar esta categoria', $page->instance()->mountedActionSchema1->toHtml());
        $page->call('mountAction', 'reuseRegistration', ['id' => $category->id])
            ->assertSet('mountedActions.0.data.service_category_id', $category->id)
            ->assertSet('mountedActions.0.data.name', 'Calibracao SERVICO')
            ->callMountedAction()->assertHasActionErrors(['confirm_duplicates'])
            ->set('mountedActions.0.data.confirm_duplicates', true)
            ->set('mountedActions.0.data.name', 'Serviço de Calibração')
            ->assertSet('mountedActions.0.data.confirm_duplicates', false)
            ->set('mountedActions.0.data.confirm_duplicates', true)
            ->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(1, ServiceCategory::count());
        $this->assertSame(2, Service::count());
        $log = DB::table('activity_logs')->where('tenant_id', $member->tenant_id)->where('action', 'service.created')->latest('id')->first();
        $this->assertSame([$service->id], json_decode($log->context, true)['duplicate_ids']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_service_drawer_selects_new_category_and_appends_a_compatible_type(): void
    {
        $member = $this->manager();
        $this->roleFor($member, PermissionKey::AssetTypesManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $existing = $this->type();
        $page = Livewire::test(ListServices::class)->mountAction('create')
            ->fillForm(['name' => 'Inspeção de teste', 'compatibility_mode' => 'specific', 'asset_type_ids' => [$existing->id]])
            ->callAction(TestAction::make('registerServiceCategory')->schemaComponent('service_category_id', 'mountedActionSchema0'), ['name' => 'Nova categoria'])
            ->assertHasNoActionErrors()->assertSet('mountedActions.0.data.service_category_id', ServiceCategory::sole()->id)
            ->callAction(TestAction::make('registerAssetType')->schemaComponent('asset_type_ids', 'mountedActionSchema0'), ['name' => 'Novo instrumento'])
            ->assertHasNoActionErrors();
        $ids = [$existing->id, AssetType::where('name', 'Novo instrumento')->sole()->id];
        $page->assertSet('mountedActions.0.data.asset_type_ids', $ids)->callMountedAction()->assertHasNoActionErrors();
        $this->assertEqualsCanonicalizing($ids, Service::sole()->assetTypeLinks()->pluck('asset_type_id')->all());
    }

    public function test_all_types_works_without_a_type_catalog_or_permission_to_manage_types(): void
    {
        $member = $this->manager();
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $this->assertDenied(fn () => app(RegisterFormOption::class)->assetType(
            $member->user, new CatalogRegistration(Service::class), null, ['name' => 'Não autorizado'],
        ));
        Livewire::test(ListServices::class)->mountAction('create')
            ->fillForm(['name' => 'Inspeção geral', 'service_category_id' => $this->category($member)->id])
            ->assertDontSee('Cadastrar tipo de equipamento')
            ->set('mountedActions.0.data.compatibility_mode', 'specific')
            ->assertDontSee('Cadastrar tipo de equipamento')
            ->set('mountedActions.0.data.compatibility_mode', 'all')
            ->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(0, AssetType::count());
        $this->assertSame(ServiceCompatibility::All, Service::sole()->equipmentCompatibility());
    }

    public function test_reusing_a_type_from_all_types_selects_it_once_without_saving_the_service(): void
    {
        $member = $this->manager();
        $this->roleFor($member, PermissionKey::AssetTypesManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $type = $this->type();
        Livewire::test(ListServices::class)->mountAction('create')
            ->fillForm(['name' => 'Inspeção'])
            ->mountAction(TestAction::make('registerAssetType')->schemaComponent('compatibility_mode', 'mountedActionSchema0'))
            ->fillForm(['name' => $type->name])
            ->call('mountAction', 'reuseRegistration', ['id' => $type->id])
            ->assertSet('mountedActions.0.data.compatibility_mode', 'specific')
            ->assertSet('mountedActions.0.data.asset_type_ids', [$type->id])
            ->assertSet('mountedActions.0.data.name', 'Inspeção');
        $this->assertSame(1, AssetType::count());
        $this->assertSame(0, Service::count());
    }

    public function test_save_update_and_deactivate_preserve_identity_authorization_and_audit(): void
    {
        $member = $this->manager();
        $category = $this->category($member);
        $types = [$this->type()->id, $this->type()->id];
        $save = app(SaveService::class);
        $service = $save->execute($member->user, null, $this->data($category, $types) + ['code' => 'FORGED']);
        $code = $service->code;
        $this->assertStringStartsWith('SVC-', $code);
        $this->assertSame('999999999999.99', $service->fresh()->suggestedPriceFor('accredited'));
        $this->assertSame($types, $service->assetTypeLinks()->orderBy('asset_type_id')->pluck('asset_type_id')->all());
        $this->assertSame(3, $service->documentDefaults()->where('generation_mode', 'imported')->whereNull('template_key')->count());
        $this->roleFor($member, PermissionKey::CertificatesApprove);
        $authorization = TechnicalAuthorization::factory()->for($service)->for($member, 'membership')->for($member, 'grantedBy')->create([
            'classification' => TechnicalClassification::NonAccredited,
        ]);
        $save->execute($member->user, $service, array_replace($this->data($category), ['prices' => ['accredited' => '15.01']]));
        $this->assertSame($code, $service->fresh()->code);
        $this->assertSame(0, $service->assetTypeLinks()->count());
        $this->assertSame('15.01', $service->fresh()->suggestedPriceFor('accredited'));
        $save->changeStatus($member->user, $service, false);
        $this->assertFalse($service->fresh()->active);
        $this->assertSame($service->id, $authorization->fresh()->service_id);
        $this->assertTrue(Gate::forUser($member->user)->allows(PermissionKey::CertificatesApprove->value, [$service, TechnicalClassification::NonAccredited]));
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'service', 'subject_id' => $service->id, 'action' => 'service.updated']);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'service_category', 'subject_id' => $category->id, 'action' => 'service_category.created']);
        $this->assertDenied(fn () => $service->delete());
        $this->assertDenied(fn () => Service::query()->delete());
        $this->assertFalse(Gate::forUser($member->user)->allows(PermissionKey::CertificatesApprove->value, [$service, TechnicalClassification::Accredited]));
    }

    public function test_service_recurrence_is_optional_audited_and_independent_of_document_requirements(): void
    {
        $member = $this->manager();
        $data = $this->data($this->category($member));
        $save = app(SaveService::class);
        $period = ['recurrence_value' => 6, 'recurrence_unit' => 'months', 'recurrence_source' => 'procedure'];
        $service = $save->execute($member->user, null, $data + $period);
        $this->assertSame($period, $service->fresh()->only(array_keys($period)));

        $data['requires_document'] = false;
        $service = $save->execute($member->user, $service, $data);
        $this->assertSame($period, $service->only(array_keys($period)));
        $this->assertFalse($service->requires_document);
        $service = $save->execute($member->user, $service, $data + ['recurrence_value' => 3]);
        $this->assertSame(3, $service->recurrence_value);
        $service = $save->execute($member->user, $service, $data + ['has_recurrence' => false] + $period);
        $this->assertSame(array_fill_keys(array_keys($period), null), $service->fresh()->only(array_keys($period)));
        $entry = DB::table('activity_logs')->where('tenant_id', $member->tenant_id)->where('action', 'service.updated')->latest('id')->first();
        $this->assertSame(3, json_decode($entry->before_data, true)['recurrence_value']);
        $this->assertNull(json_decode($entry->after_data, true)['recurrence_value']);

        foreach ([['recurrence_unit' => 'days'], ['recurrence_value' => 0] + $period, ['recurrence_value' => 10000] + $period] as $invalid) {
            try {
                DB::table('services')->where('tenant_id', $member->tenant_id)->where('id', $service->id)->update($invalid);
                $this->fail('MySQL accepted an incomplete or invalid service recurrence.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('services_recurrence_complete', $exception->getMessage());
            }
        }
    }

    public function test_recurrence_in_years_respects_the_last_supported_year_in_company_time(): void
    {
        $member = $this->manager();
        $save = app(SaveService::class);
        $data = $this->data($this->category($member)) + [
            'recurrence_value' => 7973, 'recurrence_unit' => 'years', 'recurrence_source' => 'technical',
        ];
        $this->travelTo(CarbonImmutable::parse('2027-01-01 01:00:00', 'UTC'));
        $service = $save->execute($member->user, null, $data);
        $this->assertSame(7973, $service->recurrence_value);
        $this->travelTo(CarbonImmutable::parse('2027-01-01 03:00:00', 'UTC'));
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('A periodicidade ultrapassa o ano 9999.');
        $save->execute($member->user, $service, $data);
    }

    public function test_service_drawer_saves_reopens_and_removes_a_period_without_a_document(): void
    {
        $member = $this->manager();
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $data = $this->data($this->category($member));
        $data['requires_document'] = false;
        $period = ['has_recurrence' => true, 'recurrence_value' => 90, 'recurrence_unit' => 'days', 'recurrence_source' => 'customer'];
        Livewire::test(ListServices::class)->mountAction('create')
            ->fillForm($data + ['has_recurrence' => true])
            ->assertFormFieldIsVisible('recurrence_source')->callMountedAction()
            ->assertHasActionErrors(['recurrence_value', 'recurrence_unit', 'recurrence_source'])
            ->fillForm($period)->callMountedAction()->assertHasNoActionErrors();
        $service = Service::sole();
        $this->assertSame(90, $service->recurrence_value);
        Livewire::test(ListServices::class)->mountAction(TestAction::make('edit')->table($service))
            ->assertSchemaStateSet($period)
            ->fillForm(['has_recurrence' => false])->callMountedAction()->assertHasNoActionErrors();
        $this->assertNull($service->fresh()->recurrence_value);
    }

    public function test_billing_unit_defaults_to_equipment_and_can_be_changed_without_repricing(): void
    {
        $member = $this->manager();
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $data = $this->data($this->category($member));
        unset($data['billing_unit']);
        Livewire::test(ListServices::class)->mountAction('create')->fillForm($data)
            ->assertFormFieldExists('billing_unit', fn ($field) => $field->getOptions() === [
                'unidade' => 'Unidade (por equipamento)', 'hora' => 'Hora', 'diária' => 'Diária', 'km' => 'Quilômetro (km)',
            ] && str_contains($field->toSchemaHtml(), 'A mesma unidade vale para todos os preços.'))
            ->callMountedAction()->assertHasNoActionErrors();
        $service = Service::sole();
        $this->assertSame('unidade', $service->billing_unit);
        foreach ([ServiceBillingUnit::Hour, ServiceBillingUnit::Day, ServiceBillingUnit::Kilometer] as $unit) {
            Livewire::test(ListServices::class)->mountAction(TestAction::make('edit')->table($service))
                ->assertSchemaStateSet(['billing_unit' => ServiceBillingUnit::from($service->billing_unit)])
                ->fillForm(['billing_unit' => $unit->value])->callMountedAction()->assertHasNoActionErrors();
            $this->assertSame($unit->value, $service->refresh()->billing_unit);
            $this->assertSame('999999999999.99', $service->suggestedPriceFor('accredited'));
        }
    }

    public function test_prices_are_independent_of_documents_and_changing_the_default_preserves_other_prices(): void
    {
        $member = $this->manager();
        $save = app(SaveService::class);
        $data = array_replace($this->data($this->category($member)), [
            'requires_document' => false, 'document_kinds' => [], 'default_classification' => null,
            'prices' => ['accredited' => '250,00', 'non_accredited' => '150.00', 'not_applicable' => 0],
        ]);
        $service = $save->execute($member->user, null, $data);
        $this->assertNull($service->suggestedPriceFor(null));
        $this->assertNull($service->suggestedPriceFor('unknown'));
        $this->assertSame('250.00', $service->suggestedPriceFor('accredited'));
        $this->assertSame('150.00', $service->suggestedPriceFor('non_accredited'));
        $this->assertSame('0.00', $service->suggestedPriceFor('not_applicable'));
        $this->assertNull($service->fresh()->suggested_price);
        $this->assertArrayNotHasKey('classification_prices', $service->toArray());
        $this->assertArrayNotHasKey('suggested_price', $service->fresh()->toArray());
        $this->assertSame(0, $service->documentDefaults()->count());

        $service = $save->execute($member->user, $service, array_replace($data, [
            'default_classification' => 'non_accredited', 'prices' => ['non_accredited' => '  '],
        ]));
        $this->assertNull($service->suggestedPriceFor('non_accredited'));
        $this->assertSame(['accredited' => '250.00', 'not_applicable' => '0.00'], SaveService::formData($service)['prices']);
        $log = DB::table('activity_logs')->where('tenant_id', $member->tenant_id)->where('action', 'service.updated')->sole();
        $this->assertSame('150.00', json_decode($log->before_data, true)['prices']['non_accredited']);
        $this->assertArrayNotHasKey('non_accredited', json_decode($log->after_data, true)['prices']);
    }

    public function test_legacy_input_requires_an_explicit_default_and_only_maps_to_that_classification(): void
    {
        $member = $this->manager();
        $data = $this->data($this->category($member));
        unset($data['prices']);
        $data['suggested_price'] = '15,50';
        $save = app(SaveService::class);
        $service = $save->execute($member->user, null, $data);
        $this->assertSame(['accredited' => '15.50'], SaveService::formData($service)['prices']);
        $this->expectException(ValidationException::class);
        $save->execute($member->user, $service, array_replace($data, ['default_classification' => null]));
    }

    public function test_legacy_backfill_simulates_per_tenant_and_never_reapplies_a_price(): void
    {
        $foreign = $this->manager();
        $other = Service::factory()->create(['suggested_price' => '32.00', 'default_classification' => 'non_accredited']);
        $member = $this->manager();
        $category = $this->category($member);
        $mapped = Service::factory()->create(['suggested_price' => '0.00', 'default_classification' => 'accredited']);
        $pending = Service::factory()->create(['suggested_price' => '10.00', 'default_classification' => null]);
        $migration = require database_path('migrations/2026_12_23_000100_create_service_classification_prices.php');
        $simulation = $migration->backfill(true);
        $this->assertSame(['mapped' => 1, 'pending' => 1], $simulation[$member->tenant_id]);
        $this->assertSame(['mapped' => 1, 'pending' => 0], $simulation[$foreign->tenant_id]);
        $this->assertSame(0, $mapped->classificationPrices()->count());
        $this->assertNull($pending->fresh()->legacy_price_pending);
        $this->assertEquals($simulation, $migration->backfill());
        $this->assertDatabaseHas('service_classification_prices', [
            'tenant_id' => $foreign->tenant_id, 'service_id' => $other->id, 'classification' => 'non_accredited', 'suggested_price' => '32.00',
        ]);
        $this->assertSame('0.00', $mapped->suggestedPriceFor('accredited'));
        $this->assertFalse($mapped->fresh()->legacy_price_pending);
        $this->assertTrue($pending->fresh()->legacy_price_pending);
        $this->assertSame(0, $pending->classificationPrices()->count());
        $pending->update(['default_classification' => 'non_accredited']);
        $mapped->classificationPrices()->delete();
        $this->assertSame([], $migration->backfill());
        $this->assertSame(0, $mapped->fresh()->classificationPrices()->count());
        $this->assertNull($pending->fresh()->suggestedPriceFor('non_accredited'));
        $reviewed = app(SaveService::class)->execute($member->user, $pending, array_replace($this->data($category), [
            'prices' => ['accredited' => '0.00'],
        ]));
        $this->assertFalse($reviewed->fresh()->legacy_price_pending);
        $this->assertSame('10.00', $reviewed->suggested_price);
        $this->assertSame('0.00', $reviewed->suggestedPriceFor('accredited'));
    }

    public function test_invalid_inputs_and_cross_tenant_relationships_are_denied(): void
    {
        $foreign = $this->manager();
        $foreignCategory = $this->category($foreign);
        $foreignType = $this->type();
        $foreignService = app(SaveService::class)->execute($foreign->user, null, $this->data($foreignCategory));

        $member = $this->manager();
        $category = $this->category($member);
        $type = $this->type();
        $save = app(SaveService::class);

        foreach ([
            ['service_category_id' => $foreignCategory->id],
            ['billing_unit' => 'UND'],
            ['billing_unit' => ''],
            ['compatibility_mode' => 'specific'],
            ['compatibility_mode' => 'none'],
            ['requires_asset' => 'invalid'],
            ['requires_asset' => false, 'compatibility_mode' => 'specific', 'asset_type_ids' => [$foreignType->id]],
            ['compatibility_mode' => 'optional'],
            ['asset_type_ids' => [$type->id]],
            ['compatibility_mode' => 'specific', 'asset_type_ids' => [$foreignType->id]],
            ['compatibility_mode' => 'specific', 'asset_type_ids' => [$type->id, $type->id]],
            ['prices' => ['accredited' => '1.001']],
            ['prices' => ['accredited' => 1.001]],
            ['prices' => ['accredited' => '-1']],
            ['prices' => ['accredited' => '1000000000000.00']],
            ['prices' => ['non_accredited' => false]],
            ['prices' => ['not_applicable' => '1e2']],
            ['prices' => ['unconfirmed' => '10.00']],
            ['requires_technical_approval' => false],
            ['has_recurrence' => true],
            ['recurrence_value' => 3, 'recurrence_unit' => 'months'],
            ['recurrence_value' => 1, 'recurrence_unit' => 'weeks', 'recurrence_source' => 'procedure'],
            ['recurrence_value' => 1, 'recurrence_unit' => 'years', 'recurrence_source' => 'unknown'],
            ['recurrence_value' => 0, 'recurrence_unit' => 'days', 'recurrence_source' => 'technical'],
            ['recurrence_value' => '1.5', 'recurrence_unit' => 'days', 'recurrence_source' => 'technical'],
            ['recurrence_value' => 10000, 'recurrence_unit' => 'days', 'recurrence_source' => 'technical'],
            ['execution_modes' => 'invalid'],
            ['document_kinds' => ['accredited' => 'native']],
        ] as $invalid) {
            try {
                $save->execute($member->user, null, array_replace($this->data($category), $invalid));
                $this->fail('Invalid catalog payload was accepted.');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, Service::query()->count());
        $this->assertDenied(fn () => $save->execute($member->user, $foreignService, $this->data($category)));
        $this->assertDenied(fn () => app(SaveServiceCategory::class)->execute($member->user, $foreignCategory, ['name' => 'Invasão', 'active' => true]));
        $service = $save->execute($member->user, null, array_replace($this->data($category), [
            'requires_asset' => false, 'requires_document' => false, 'requires_technical_approval' => false, 'document_kinds' => [],
        ]));
        $this->assertSame(0, $service->documentDefaults()->count());
        $this->assertFalse($service->requires_asset);

        $unprivileged = TenantMembership::factory()->create();
        $this->activate($unprivileged);
        $this->assertDenied(fn () => $save->execute($unprivileged->user, null, $this->data($category)));
        $this->assertDenied(fn () => app(SaveServiceCategory::class)->execute($unprivileged->user, null, ['name' => 'Negado', 'active' => true]));
    }

    public function test_compatibility_and_execution_requirement_are_independent_in_create_and_edit(): void
    {
        $member = $this->manager();
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $type = $this->type();
        $category = $this->category($member);
        Livewire::test(ListServices::class)->mountAction('create')
            ->fillForm(['name' => 'Consultoria', 'service_category_id' => $category->id])
            ->assertSet('mountedActions.0.data.requires_asset', true)
            ->assertFormFieldExists('compatibility_mode', fn ($field) => $field->getOptions() === [
                'all' => 'Todos os tipos', 'specific' => 'Tipos específicos',
            ])
            ->set('mountedActions.0.data.compatibility_mode', 'specific')
            ->assertFormFieldIsVisible('asset_type_ids')
            ->set('mountedActions.0.data.asset_type_ids', [$type->id])
            ->set('mountedActions.0.data.requires_asset', false)
            ->assertSet('mountedActions.0.data.asset_type_ids', [$type->id])
            ->callMountedAction()->assertHasNoActionErrors();
        $service = Service::sole();
        $this->assertFalse($service->requires_asset);
        $this->assertTrue($service->acceptsAssetType($type->id));
        $this->assertSame(ServiceCompatibility::Specific, $service->equipmentCompatibility());
        $this->assertNull($service->soleAssetTypeId());
        $code = $service->code;
        Livewire::test(ListServices::class)->mountAction(TestAction::make('edit')->table($service))
            ->assertFormFieldDoesNotExist('code')
            ->assertFormFieldIsVisible('commercial_description')
            ->assertSet('mountedActions.0.data.requires_asset', false)
            ->set('mountedActions.0.data.compatibility_mode', 'all')
            ->assertSet('mountedActions.0.data.asset_type_ids', [])
            ->assertFormFieldIsHidden('asset_type_ids')
            ->assertSet('mountedActions.0.data.requires_asset', false)
            ->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(ServiceCompatibility::All, $service->refresh()->equipmentCompatibility());
        $this->assertFalse($service->requires_asset);
        $this->assertTrue($service->acceptsAssetType($type->id));
        $this->assertSame($code, $service->code);
        $this->assertSame(0, $service->assetTypeLinks()->count());
    }

    public function test_category_status_and_compatibility_changes_preserve_existing_links(): void
    {
        $member = $this->manager();
        $category = $this->category($member);
        $type = $this->type();
        $save = app(SaveService::class);
        $service = $save->execute($member->user, null, $this->data($category, [$type->id]));
        app(SaveServiceCategory::class)->changeStatus($member->user, $category, false);
        $this->assertFalse($category->fresh()->active);
        $this->assertTrue($service->fresh()->active);
        $this->assertSame($category->id, $service->fresh()->service_category_id);
        try {
            $save->execute($member->user, null, $this->data($category));
            $this->fail('Inactive category accepted a new link.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('service_category_id', $exception->errors());
        }
        $type->update(['active' => false]);
        $service = $save->execute($member->user, $service, $this->data($category, [$type->id]));
        $this->assertSame([$type->id], $service->assetTypeLinks()->pluck('asset_type_id')->all());
        $service = $save->execute($member->user, $service, $this->data($category));
        $this->assertSame(ServiceCompatibility::All, $service->compatibility_mode);
        $this->assertSame(0, $service->assetTypeLinks()->count());
        $this->assertDenied(fn () => $category->delete());
    }

    public function test_mysql_composite_foreign_keys_and_uniqueness(): void
    {
        $foreign = $this->manager();
        $foreignCategory = $this->category($foreign);
        $foreignType = $this->type();
        $foreignService = app(SaveService::class)->execute($foreign->user, null, $this->data($foreignCategory));

        $member = $this->manager();
        $category = $this->category($member);
        $type = $this->type();
        $service = app(SaveService::class)->execute($member->user, null, $this->data($category, [$type->id]));
        foreach ([
            fn () => $service->update(['service_category_id' => $foreignCategory->id]),
            fn () => $service->assetTypeLinks()->create(['asset_type_id' => $foreignType->id]),
            fn () => $service->assetTypeLinks()->create(['asset_type_id' => $type->id]),
            fn () => $service->classificationPrices()->create(['classification' => 'accredited', 'suggested_price' => '1.00']),
            fn () => $foreignService->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '1.00']),
            fn () => DB::table('service_document_defaults')->insert([
                'tenant_id' => $member->tenant_id, 'service_id' => $foreignService->id,
                'classification' => 'accredited', 'document_kind' => 'certificate', 'generation_mode' => 'imported',
            ]),
            fn () => $service->documentDefaults()->create(['classification' => 'accredited', 'document_kind' => 'certificate', 'generation_mode' => 'imported']),
            fn () => DB::table('service_categories')->where('id', $category->id)->delete(),
        ] as $invalid) {
            try {
                $invalid();
                $this->fail('MySQL accepted an invalid relationship.');
            } catch (QueryException $exception) {
                $this->assertSame('23000', $exception->getCode());
            }
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_filament_contextual_categories_and_service_actions(): void
    {
        $member = $this->manager();
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        Livewire::test(ListServiceCategories::class)->callAction('create', data: ['name' => 'Categoria teste', 'active' => true])
            ->assertHasNoActionErrors();
        $category = ServiceCategory::query()->sole();
        $type = $this->type();
        Livewire::test(ListServices::class)
            ->callAction('create', data: array_replace($this->data($category, [$type->id]), ['prices' => ['accredited' => '12,345']]))
            ->assertHasActionErrors(['prices.accredited']);
        Livewire::test(ListServices::class)
            ->callAction('create', data: $this->data($category, [$type->id]))
            ->assertHasNoActionErrors();
        $service = Service::query()->sole();
        $this->assertSame('specific', $service->compatibility_mode->value);
        $this->assertSame([$type->id], $service->assetTypeLinks()->pluck('asset_type_id')->all());
        Livewire::test(ListServices::class)->assertCanSeeTableRecords([$service])
            ->assertSee('Preço do padrão')->assertSee('R$ 999.999.999.999,99')
            ->mountAction(TestAction::make('edit')->table($service))
            ->assertSchemaStateSet(['compatibility_mode' => ServiceCompatibility::Specific, 'asset_type_ids' => [$type->id]])
            ->fillForm(['name' => 'Serviço editado', 'prices' => ['accredited' => '25.20']])->callMountedAction()
            ->assertHasNoActionErrors()
            ->callAction(TestAction::make('changeStatus')->table($service))->assertHasNoActionErrors();
        $this->assertSame('Serviço editado', $service->fresh()->name);
        $this->assertSame('25.20', $service->fresh()->suggestedPriceFor('accredited'));
        $this->assertFalse($service->fresh()->active);
        $this->assertSame([$type->id], $service->assetTypeLinks()->pluck('asset_type_id')->all());

        $url = '/app/'.$member->tenant->slug.'/settings/services';
        $this->get($url)->assertOk()->assertSee('Catálogo de serviços');
        $this->get($url.'/categories')->assertOk()->assertSee('Categorias de serviços');
        $unprivileged = TenantMembership::factory()->create();
        $this->actingAs($unprivileged->user);
        $this->get('/app/'.$unprivileged->tenant->slug.'/settings/services')->assertForbidden();
        $this->get('/app/'.$unprivileged->tenant->slug.'/settings/services/categories')->assertForbidden();
    }
}
