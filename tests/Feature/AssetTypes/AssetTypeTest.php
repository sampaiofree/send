<?php

namespace Tests\Feature\AssetTypes;

use App\Actions\AssetTypes\SaveAssetType;
use App\Enums\PermissionKey;
use App\Filament\Resources\AssetTypeResource\Pages\CreateAssetType;
use App\Filament\Resources\AssetTypeResource\Pages\EditAssetType;
use App\Filament\Resources\AssetTypeResource\Pages\ListAssetTypes;
use App\Models\AssetType;
use App\Models\AssetTypeVersion;
use App\Models\TenantMembership;
use App\Services\AssetTypes\SpecificationValidator;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;

class AssetTypeTest extends AuthorizationTestCase
{
    private function manager(): TenantMembership
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::AssetTypesManage);

        return $member;
    }

    private function data(): array
    {
        return ['name' => 'Manômetro', 'active' => true, 'fields' => [
            ['label' => 'Faixa', 'type' => 'decimal', 'required' => true, 'min' => '0.000000000000000001', 'max' => '100.000000000000000001', 'unit' => 'bar'],
            ['label' => 'Digital', 'type' => 'boolean', 'required' => false],
        ]];
    }

    public function test_inactive_type_requires_confirmation_but_editing_unchanged_identity_does_not(): void
    {
        $manager = $this->manager();
        $this->actingAs($manager->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($manager->tenant);
        $save = app(SaveAssetType::class);
        $save->execute($manager->user, null, ['active' => false] + $this->data());
        Livewire::test(CreateAssetType::class)->fillForm(['name' => 'MANOMETRO'])
            ->assertSee('Inativo')->assertDontSee('Usar este tipo')
            ->call('create')->assertHasFormErrors(['confirm_duplicates'])
            ->fillForm(['confirm_duplicates' => true])->call('create')->assertHasNoFormErrors();
        $type = AssetType::where('active', true)->sole();
        $save->execute($manager->user, $type, [
            'name' => $type->name, 'description' => 'Revisado', 'fields' => [], 'active' => true,
        ], $type->current_version_id);
        $this->assertSame('Revisado', $type->fresh()->description);
    }

    public function test_schema_versions_stable_keys_and_stale_editor(): void
    {
        $actor = $this->manager()->user;
        $save = app(SaveAssetType::class);
        $type = $save->execute($actor, null, $this->data());
        $first = $type->currentVersion;
        $data = $this->data();
        $data['fields'] = $first->schema['fields'];
        $data['name'] = 'Manômetro demo';
        $type = $save->execute($actor, $type, $data, $first->id);
        $this->assertSame($first->id, $type->current_version_id);
        $data['fields'][0]['label'] = 'Faixa nominal';
        $type = $save->execute($actor, $type, $data, $first->id);
        $this->assertSame(2, $type->currentVersion->version_no);
        $this->assertSame($first->schema['fields'][0]['key'], $type->currentVersion->schema['fields'][0]['key']);
        $this->assertSame('Faixa', $first->fresh()->schema['fields'][0]['label']);
        $this->assertDenied(fn () => $first->update(['schema' => ['fields' => []]]));
        $this->assertDenied(fn () => AssetTypeVersion::query()->delete());
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'asset_type', 'action' => 'asset_type.updated']);
        $this->expectException(ValidationException::class);
        $save->execute($actor, $type, $data, $first->id);
    }

    public function test_retired_key_cannot_be_reintroduced(): void
    {
        $actor = $this->manager()->user;
        $save = app(SaveAssetType::class);
        $type = $save->execute($actor, null, $this->data());
        $fields = $type->currentVersion->schema['fields'];
        $data = $this->data();
        $data['fields'] = [$fields[0]];
        $type = $save->execute($actor, $type, $data, $type->current_version_id);
        $data['fields'][] = $fields[1];
        $this->expectException(ValidationException::class);
        $save->execute($actor, $type, $data, $type->current_version_id);
    }

    public function test_values_keep_precision_and_false(): void
    {
        $validator = app(SpecificationValidator::class);
        $schema = $validator->schema($this->data()['fields']);
        [$decimal, $boolean] = array_column($schema['fields'], 'key');
        $values = [$decimal => '100.000000000000000001', $boolean => false];
        $this->assertSame($values, $validator->values($schema, $values));
        $this->expectException(ValidationException::class);
        $validator->values($schema, [$decimal => '100.000000000000000002']);
    }

    public function test_cross_tenant_and_missing_permission_are_denied(): void
    {
        $manager = $this->manager();
        $save = app(SaveAssetType::class);
        $type = $save->execute($manager->user, null, $this->data());
        $other = $this->manager();
        $this->assertNull(AssetType::query()->find($type->id));
        $this->assertDenied(fn () => $save->execute($other->user, $type, $this->data(), $type->current_version_id));
        $unprivileged = TenantMembership::factory()->create();
        $this->activate($unprivileged);
        $this->assertDenied(fn () => $save->execute($unprivileged->user, null, $this->data()));
    }

    public function test_mysql_rejects_current_version_of_another_type_and_duplicate_version_number(): void
    {
        $actor = $this->manager()->user;
        $save = app(SaveAssetType::class);
        $first = $save->execute($actor, null, $this->data());
        $second = $save->execute($actor, null, ['name' => 'Termômetro'] + $this->data());
        try {
            $first->currentVersion()->associate($second->currentVersion);
            $first->save();
            $this->fail('Foreign key should reject version of another type.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', $exception->getCode());
        }
        $this->expectException(QueryException::class);
        $first->versions()->create([
            'version_no' => 1,
            'schema' => $second->currentVersion->schema,
            'created_by_membership_id' => $second->currentVersion->created_by_membership_id,
        ]);
    }

    public function test_all_field_types_and_invalid_values(): void
    {
        $validator = app(SpecificationValidator::class);
        $schema = $validator->schema([
            ['label' => 'Texto', 'type' => 'string', 'required' => true, 'max_length' => 10],
            ['label' => 'Inteiro', 'type' => 'integer', 'required' => true, 'min' => '-2', 'max' => '20'],
            ['label' => 'Data', 'type' => 'date', 'required' => true],
            ['label' => 'Opção', 'type' => 'select', 'required' => true, 'options' => ['A', 'B']],
        ]);
        [$text, $integer, $date, $select] = array_column($schema['fields'], 'key');
        $values = [$text => 'Exemplo', $integer => '10', $date => '2026-12-17', $select => 'A'];
        $this->assertSame($values, $validator->values($schema, $values));
        foreach ([$text => '<script>', $integer => '1.2', $date => '2026-02-30', $select => 'C', 'unknown' => 'x'] as $key => $invalid) {
            try {
                $validator->values($schema, array_replace($values, [$key => $invalid]));
                $this->fail('Invalid value accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('specifications.'.$key, $exception->errors());
            }
        }
    }

    public function test_invalid_schema_payload_and_field_order(): void
    {
        $validator = app(SpecificationValidator::class);
        $fields = $this->data()['fields'];
        foreach ([
            ['label' => '<b>HTML</b>'],
            ['type' => 'javascript'],
            ['min' => '101'],
            ['formula' => '1+1'],
        ] as $invalid) {
            try {
                $validator->schema([array_replace($fields[0], $invalid)]);
                $this->fail('Invalid schema accepted.');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $actor = $this->manager()->user;
        $save = app(SaveAssetType::class);
        $type = $save->execute($actor, null, $this->data());
        $data = $this->data();
        $reordered = array_reverse($type->currentVersion->schema['fields']);
        $data['fields'] = $reordered;
        $type = $save->execute($actor, $type, $data, $type->current_version_id);
        $this->assertSame(2, $type->currentVersion->version_no);
        $this->assertSame(array_column($reordered, 'key'), array_column($type->currentVersion->schema['fields'], 'key'));
    }

    public function test_filament_create_edit_list(): void
    {
        $member = $this->manager();
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        Livewire::test(CreateAssetType::class)->fillForm($this->data())
            ->assertFormFieldDoesNotExist('request_attributes')->assertDontSee('Dados básicos na solicitação')
            ->assertSee('Exibir na solicitação')->call('create')->assertHasNoFormErrors();
        $type = AssetType::query()->sole();
        Livewire::test(EditAssetType::class, ['record' => $type->id])
            ->assertFormFieldDoesNotExist('request_attributes')->assertDontSee('Dados básicos na solicitação')
            ->assertSee('Exibir na solicitação')->fillForm(['name' => 'Editado'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(1, $type->versions()->count());
        Livewire::test(ListAssetTypes::class)->assertCanSeeTableRecords([$type]);
    }
}
