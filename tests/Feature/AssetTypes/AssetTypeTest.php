<?php

namespace Tests\Feature\AssetTypes;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Registrations\CatalogRegistration;
use App\Actions\Registrations\RegisterFormOption;
use App\Enums\PermissionKey;
use App\Enums\SpecificationType;
use App\Filament\Resources\AssetTypeResource\Pages\CreateAssetType;
use App\Filament\Resources\AssetTypeResource\Pages\EditAssetType;
use App\Filament\Resources\AssetTypeResource\Pages\ListAssetTypes;
use App\Models\AssetType;
use App\Models\AssetTypeVersion;
use App\Models\Service;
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

    public function test_quick_registration_creates_the_initial_schema_with_server_assigned_keys(): void
    {
        $member = $this->manager();
        $this->roleFor($member, PermissionKey::ServicesManage);
        $register = app(RegisterFormOption::class);
        $origin = new CatalogRegistration(Service::class);
        $fields = $this->data()['fields'];
        $fields[0]['key'] = '  ';
        $fields[] = ['label' => 'Escala', 'type' => 'select', 'options' => ['A', 'B'], 'required' => false];
        $type = $register->assetType($member->user, $origin, null, [
            'name' => 'Manômetro', 'fields' => $fields, 'active' => false, 'change_reason' => 'Ignorar',
        ]);
        $version = $type->versions()->sole();
        $this->assertTrue($type->active);
        $this->assertSame($version->id, $type->current_version_id);
        $this->assertSame(1, $version->version_no);
        $this->assertNull($version->change_reason);
        $saved = $version->schema['fields'];
        $this->assertSame(['Faixa', 'Digital', 'Escala'], array_column($saved, 'label'));
        $this->assertSame('100.000000000000000001', $saved[0]['max']);
        $this->assertSame(['A', 'B'], $saved[2]['options']);
        $this->assertCount(3, array_unique(array_column($saved, 'key')));
        $this->assertMatchesRegularExpression('/^field_[a-f0-9]{32}$/', $saved[0]['key']);
        $this->assertSame(['manufacturer', 'model', ...array_column($saved, 'key')], array_column($version->requestFields(), 'key'));
        $this->assertSame([], array_column($saved, 'show_in_customer_request'));
        $this->assertTrue($saved[0]['required']);
        $this->assertSame([false, false, false, false, false], array_column($version->requestFields(), 'required'));
        $empty = $register->assetType($member->user, $origin, null, ['name' => 'Sensor']);
        $this->assertSame([], $empty->currentVersion->schema['fields']);
    }

    public function test_quick_registration_rejects_invalid_definitions_without_creating_a_type(): void
    {
        $member = $this->manager();
        $this->roleFor($member, PermissionKey::ServicesManage);
        $register = app(RegisterFormOption::class);
        $origin = new CatalogRegistration(Service::class);
        $field = $this->data()['fields'][0];
        foreach ([
            'fields' => 'invalid',
            'fields.0' => [['formula' => '1+1'] + $field],
            'fields.0.label' => [['key' => 'manufacturer'] + $field],
            'fields.0.max' => [['max' => '-1'] + $field],
            'fields.0.options' => [['type' => 'select', 'options' => ['A', 'A']] + $field],
        ] as $path => $invalid) {
            try {
                $register->assetType($member->user, $origin, null, ['name' => 'Manômetro', 'fields' => $invalid]);
                $this->fail('Invalid schema accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($path, $exception->errors());
            }
        }
        $this->assertSame(0, AssetType::count());
        $this->assertSame(0, AssetTypeVersion::count());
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

    public function test_legacy_visibility_flags_are_ignored_without_rewriting_the_schema(): void
    {
        $member = $this->manager();
        $save = app(SaveAssetType::class);
        $data = $this->data();
        $type = $save->execute($member->user, null, $data);
        $data['fields'] = $type->currentVersion->schema['fields'];
        $fields = $data['fields'];
        $fields[0]['show_in_customer_request'] = false;
        $fields[1]['show_in_customer_request'] = true;
        $legacy = $type->versions()->create([
            'version_no' => 2, 'schema' => ['fields' => $fields], 'created_by_membership_id' => $member->id,
        ]);
        $type->currentVersion()->associate($legacy);
        $type->save();
        $this->assertSame(['Fabricante', 'Modelo', 'Faixa', 'Digital'], array_column($legacy->requestFields(), 'label'));
        $this->assertSame([], array_column($legacy->requestFields(), 'show_in_customer_request'));
        $type = $save->execute($member->user, $type, $data, $legacy->id);
        $this->assertSame($legacy->id, $type->current_version_id);

        $data['fields'] = $fields;
        $data['fields'][0]['unit'] = 'psi';
        $type = $save->execute($member->user, $type, $data, $legacy->id);
        $this->assertSame(3, $type->currentVersion->version_no);
        $this->assertSame([], array_column($type->currentVersion->schema['fields'], 'show_in_customer_request'));
        $this->assertEquals($fields, $legacy->fresh()->schema['fields']);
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

    public function test_numeric_range_accepts_exact_decimal_bounds_and_omits_empty_input_until_review(): void
    {
        $validator = app(SpecificationValidator::class);
        $schema = $validator->schema([[
            'label' => 'Faixa de temperatura', 'type' => 'range', 'required' => true,
            'min' => '-50,000000000000000001', 'max' => '300', 'unit' => ' °C ',
        ]]);
        $field = $schema['fields'][0];
        $key = $field['key'];
        $this->assertSame('Faixa numérica', SpecificationType::Range->getLabel());
        $this->assertSame('-50.000000000000000001', $field['min']);
        $pair = ['from' => $field['min'], 'to' => '300'];
        $input = [$key => ['to' => 300, 'from' => '-50,000000000000000001']];
        $this->assertSame([$key => $pair], $validator->partialInput($schema, $input));
        $this->assertSame([$key => $pair], $validator->values($schema, [$key => $pair]));
        $this->assertSame('-50,000000000000000001 a 300 °C', SpecificationType::formatRange($pair, $field['unit']));
        $zero = ['from' => '0', 'to' => '0'];
        $this->assertSame([$key => $zero], $validator->partialInput($schema, [$key => $zero]));
        $this->assertSame('0 a 0', SpecificationType::formatRange($zero));
        foreach ([null, [], ['from' => null, 'to' => '']] as $blank) {
            $this->assertSame([], $validator->partialInput($schema, [$key => $blank]));
        }
        $this->expectException(ValidationException::class);
        $validator->values($schema, []);
    }

    public function test_numeric_range_rejects_partial_inverted_malformed_or_out_of_bounds_values(): void
    {
        $validator = app(SpecificationValidator::class);
        $definition = ['label' => 'Temperatura', 'type' => 'range', 'required' => false, 'min' => '-50', 'max' => '300'];
        $schema = $validator->schema([$definition]);
        $key = $schema['fields'][0]['key'];
        $this->assertArrayNotHasKey('unit', $schema['fields'][0]);
        foreach ([
            ['.from', ['to' => '0']],
            ['.to', ['from' => '0', 'to' => null]],
            ['.from', ['from' => '-50.000000000000000001', 'to' => '300']],
            ['.to', ['from' => '0', 'to' => '300,000000000000000001']],
            ['.to', ['from' => '-1', 'to' => '-1.000000000000000001']],
            ['.from', ['from' => '1e-5', 'to' => '10']],
            ['.to', ['from' => '0', 'to' => ['1']]],
            ['', ['from' => null, 'to' => null, 'extra' => '']],
            ['', '-50 a 300'],
        ] as [$suffix, $invalid]) {
            try {
                $validator->partialInput($schema, [$key => $invalid]);
                $this->fail('Invalid range accepted.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey("specifications.$key".$suffix, $error->errors());
            }
        }
        foreach ([['from' => '1,5', 'to' => '2'], ['from' => '', 'to' => '']] as $invalid) {
            try {
                $validator->values($schema, [$key => $invalid], requireComplete: false);
                $this->fail('Malformed snapshot accepted.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey("specifications.$key.from", $error->errors());
            }
        }
        $this->expectException(ValidationException::class);
        $validator->schema([['min' => '301'] + $definition]);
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

    public function test_unit_is_optional_free_text_only_for_numeric_fields(): void
    {
        $schema = app(SpecificationValidator::class)->schema([
            ['label' => 'Temperatura', 'type' => 'decimal', 'unit' => ' °C ', 'required' => false],
            ['label' => 'Comprimento', 'type' => 'integer', 'unit' => 'mm', 'required' => false],
            ['label' => 'Contagem', 'type' => 'integer', 'required' => false],
            ['label' => 'Tipo de sonda', 'type' => 'string', 'unit' => 'mm', 'required' => false],
        ]);
        $this->assertSame(['°C', 'mm'], array_column($schema['fields'], 'unit'));
    }

    public function test_invalid_schema_payload_and_field_order(): void
    {
        $validator = app(SpecificationValidator::class);
        $fields = $this->data()['fields'];
        foreach ([
            ['label' => '<b>HTML</b>'],
            ['type' => 'javascript'],
            ['min' => '101'],
            ['unit' => str_repeat('a', 81)],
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
        $data = $this->data();
        $data['fields'][] = ['label' => 'Temperatura de operação', 'type' => 'range', 'unit' => '°C', 'required' => false];
        Livewire::test(CreateAssetType::class)->fillForm($data)
            ->assertDontSee('Versão atual')->assertDontSee('send-field-summary', false)
            ->assertFormFieldDoesNotExist('request_attributes')->assertDontSee('Dados básicos na solicitação')
            ->assertDontSee('Exibir na solicitação')->call('create')->assertHasNoFormErrors();
        $type = AssetType::query()->sole();
        Livewire::test(EditAssetType::class, ['record' => $type->id])
            ->assertSee('Faixa numérica')->assertSee('Temperatura de operação')
            ->assertSee('Versão atual · 1')->assertSee('data-technical-field-count', false)
            ->assertSee('send-field-summary', false)->assertSee('send-field-required', false)
            ->assertSee('Somente alterações nos campos técnicos geram uma nova versão.')
            ->assertFormFieldDoesNotExist('request_attributes')->assertDontSee('Dados básicos na solicitação')
            ->assertDontSee('Exibir na solicitação')->fillForm(['name' => 'Editado'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(1, $type->versions()->count());
        Livewire::test(ListAssetTypes::class)->assertCanSeeTableRecords([$type]);
    }
}
