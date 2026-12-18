<?php

namespace Tests\Feature\Services;

use App\Actions\Services\SaveService;
use App\Actions\Services\SaveServiceCategory;
use App\Enums\PermissionKey;
use App\Enums\ServiceCompatibility;
use App\Enums\TechnicalClassification;
use App\Filament\Resources\ServiceCategoryResource\Pages\ListServiceCategories;
use App\Filament\Resources\ServiceResource\Pages\ListServices;
use App\Models\AssetType;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\TechnicalAuthorization;
use App\Models\TenantMembership;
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
        $member = TenantMembership::factory()->create();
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
            'suggested_price' => '999999999999,99', 'execution_modes' => 'both',
            'compatibility_mode' => $ids === [] ? 'all' : 'specific', 'asset_type_ids' => $ids,
            'default_classification' => 'accredited', 'requires_asset' => true,
            'requires_document' => true, 'requires_technical_approval' => true, 'active' => true,
            'document_kinds' => ['accredited' => 'certificate', 'non_accredited' => 'certificate', 'not_applicable' => 'report'],
        ];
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
        $this->assertSame('999999999999.99', $service->fresh()->suggested_price);
        $this->assertSame($types, $service->assetTypeLinks()->orderBy('asset_type_id')->pluck('asset_type_id')->all());
        $this->assertSame(3, $service->documentDefaults()->where('generation_mode', 'imported')->whereNull('template_key')->count());
        $this->roleFor($member, PermissionKey::CertificatesApprove);
        $authorization = TechnicalAuthorization::factory()->for($service)->for($member, 'membership')->for($member, 'grantedBy')->create([
            'classification' => TechnicalClassification::NonAccredited,
        ]);
        $save->execute($member->user, $service, array_replace($this->data($category), ['suggested_price' => '15.01']));
        $this->assertSame($code, $service->fresh()->code);
        $this->assertSame(0, $service->assetTypeLinks()->count());
        $this->assertSame('15.01', $service->fresh()->suggested_price);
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
            ['compatibility_mode' => 'specific'],
            ['asset_type_ids' => [$type->id]],
            ['compatibility_mode' => 'specific', 'asset_type_ids' => [$foreignType->id]],
            ['compatibility_mode' => 'specific', 'asset_type_ids' => [$type->id, $type->id]],
            ['suggested_price' => '1.001'],
            ['suggested_price' => 1.001],
            ['suggested_price' => '-1'],
            ['suggested_price' => '1000000000000.00'],
            ['requires_technical_approval' => false],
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
            ->callAction('create', data: array_replace($this->data($category, [$type->id]), ['suggested_price' => '12,345']))
            ->assertHasActionErrors(['suggested_price']);
        Livewire::test(ListServices::class)
            ->callAction('create', data: $this->data($category, [$type->id]))
            ->assertHasNoActionErrors();
        $service = Service::query()->sole();
        $this->assertSame('specific', $service->compatibility_mode->value);
        $this->assertSame([$type->id], $service->assetTypeLinks()->pluck('asset_type_id')->all());
        Livewire::test(ListServices::class)->assertCanSeeTableRecords([$service])
            ->mountAction(TestAction::make('edit')->table($service))
            ->assertSchemaStateSet(['compatibility_mode' => ServiceCompatibility::Specific, 'asset_type_ids' => [$type->id]])
            ->fillForm(['name' => 'Serviço editado', 'suggested_price' => '25.20'])->callMountedAction()
            ->assertHasNoActionErrors()
            ->callAction(TestAction::make('changeStatus')->table($service))->assertHasNoActionErrors();
        $this->assertSame('Serviço editado', $service->fresh()->name);
        $this->assertSame('25.20', $service->fresh()->suggested_price);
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
