<?php

namespace Tests\Feature\Customers;

use App\Actions\Customers\ManageCustomers;
use App\Enums\FilePurpose;
use App\Enums\PermissionKey;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\CustomerLocation;
use App\Models\TenantMembership;
use App\Services\Files\PrivateFiles;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Authorization\AuthorizationTestCase;

class CustomerRegistryTest extends AuthorizationTestCase
{
    private function member(): TenantMembership
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomersManage);

        return $member;
    }

    private function data(string $code = 'DEMO-01'): array
    {
        return [
            'internal_code' => $code,
            'person_type' => 'company',
            'legal_name' => 'Empresa Fictícia',
            'trade_name' => 'Demo',
            'tax_id' => '12.345.678/0001-95',
            'email' => 'contato@example.test',
            'primary_address' => ['street' => 'Rua Fictícia', 'city' => 'Rio de Janeiro', 'state' => 'RJ'],
            'new_contacts' => [['name' => 'Contato Demo', 'email' => 'pessoa@example.test']],
            'new_locations' => [['name' => 'Embarcação Demo', 'type' => 'vessel']],
        ];
    }

    public function test_integrated_creation_and_stable_primary_address_with_audit(): void
    {
        $member = $this->member();
        $manage = app(ManageCustomers::class);
        $customer = $manage->save($member->user, null, $this->data());
        $this->assertSame('12345678000195', $customer->tax_id);
        $primaryId = $customer->primary_location_id;
        $this->assertNotNull($primaryId);
        $this->assertSame('Rio de Janeiro', $customer->primaryLocation->address['city']);
        $this->assertCount(1, $customer->contacts);
        $this->assertCount(2, $customer->locations);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'customer', 'customer_id' => $customer->id, 'action' => 'customer.created']);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'customer_contact', 'customer_id' => $customer->id]);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'customer_location', 'customer_id' => $customer->id]);

        $data = $this->data();
        unset($data['new_contacts'], $data['new_locations']);
        $data['primary_address'] = ['city' => 'Niterói'];
        $data['legal_name'] = 'Empresa Atualizada';
        $data['tenant_id'] = 999;
        $data['primary_location_id'] = $customer->locations()->where('code', 'LOC-002')->sole()->id;
        $data['active'] = false;
        $customer = $manage->save($member->user, $customer, $data)->fresh();
        $this->assertSame($primaryId, $customer->primary_location_id);
        $this->assertSame('Niterói', $customer->primaryLocation->address['city']);
        $this->assertSame($member->tenant_id, $customer->tenant_id);
        $this->assertTrue($customer->active);
        $this->assertCount(2, $customer->locations);
        $this->assertDatabaseHas('activity_logs', ['customer_id' => $customer->id, 'action' => 'customer.updated']);
        $this->assertStringNotContainsString('12345678000195', ActivityLog::query()->where('customer_id', $customer->id)->get()->toJson());

        $data['primary_address'] = [];
        $customer = $manage->save($member->user, $customer, $data)->fresh();
        $this->assertSame($primaryId, $customer->primary_location_id);
        $this->assertNull($customer->primaryLocation->address);
    }

    public function test_registration_names_lose_only_leading_whitespace_before_validation(): void
    {
        $member = $this->member();
        $manage = app(ManageCustomers::class);
        $spaces = " \t\u{00A0}\u{2003}\u{3000}";
        $notes = $spaces."Texto  livre\n  Segunda linha";
        $legalName = str_repeat('Á', 255);
        $customer = $manage->save($member->user, null, [
            'person_type' => 'company',
            'legal_name' => $spaces.$legalName,
            'trade_name' => $spaces,
            'notes' => $notes,
            'new_contacts' => [['name' => $spaces.'Ana  Maria ', 'notes' => $notes]],
            'new_locations' => [[
                'name' => $spaces.'Unidade  Sul', 'type' => 'facility',
                'responsible_name' => $spaces.'João  Silva', 'notes' => $notes,
            ]],
        ])->fresh();

        $this->assertSame($legalName, $customer->legal_name);
        $this->assertNull($customer->trade_name);
        $this->assertSame($notes, $customer->notes);
        $contact = $customer->contacts()->sole();
        $this->assertSame('Ana  Maria ', $contact->name);
        $this->assertSame($notes, $contact->notes);
        $location = $customer->locations()->sole();
        $this->assertSame('Unidade  Sul', $location->name);
        $this->assertSame('João  Silva', $location->responsible_name);
        $this->assertSame($notes, $location->notes);

        $location = $manage->saveLocation($member->user, $customer, $location, [
            'name' => $spaces.'0', 'type' => 'facility', 'responsible_name' => $spaces,
        ]);
        $this->assertSame('0', $location->name);
        $this->assertNull($location->responsible_name);
    }

    public function test_required_names_cannot_contain_only_unicode_whitespace(): void
    {
        $member = $this->member();
        $manage = app(ManageCustomers::class);
        foreach (['legal_name', 'new_contacts.0.name', 'new_locations.0.name'] as $field) {
            $data = $this->data();
            data_set($data, $field, "\u{00A0}\u{2003}");
            try {
                $manage->save($member->user, null, $data);
                $this->fail("Blank name accepted for {$field}.");
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey($field, $failure->errors());
            }
        }
        $this->assertSame(0, Customer::query()->count());
    }

    public function test_documents_are_optional_validated_by_type_and_not_unique(): void
    {
        $member = $this->member();
        $manage = app(ManageCustomers::class);

        $profiles = [
            ['individual', '529.982.247-25'],
            ['company', '12.345.678/0001-95'],
            ['company', '12.ABC.345/01DE-35'],
            ['company', null],
            ['company', '12.345.678/0001-95'],
        ];
        foreach ($profiles as $i => [$type, $document]) {
            $data = ['internal_code' => 'VALID-'.$i, 'person_type' => $type, 'legal_name' => 'Demo', 'tax_id' => $document];
            $manage->save($member->user, null, $data);
        }
        $this->assertSame(2, Customer::query()->where('tax_id', '12345678000195')->count());
        $this->assertDatabaseHas('customers', ['tax_id' => '12ABC34501DE35']);
        foreach ([['individual', '000.000.000-00'], ['individual', '0'], ['individual', '--'], ['individual', '12.345.678/0001-95'], ['company', '12.ABC.345/01DE-36'], ['company', '12.345.678/0001-99'], ['company', '529.982.247-25']] as [$type, $document]) {
            try {
                $manage->save($member->user, null, ['internal_code' => 'INVALID', 'person_type' => $type, 'legal_name' => 'Demo', 'tax_id' => $document]);
                $this->fail('Invalid document accepted.');
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey('tax_id', $failure->errors());
            }
        }
        $this->assertSame(count($profiles), Customer::query()->count());
    }

    public function test_contact_and_location_changes_and_inactivation_preserve_history(): void
    {
        $member = $this->member();
        $manage = app(ManageCustomers::class);
        $customer = $manage->save($member->user, null, $this->data());
        $contact = $customer->contacts()->sole();
        $location = $customer->locations()->where('code', 'LOC-002')->sole();
        $contact = $manage->saveContact($member->user, $customer, $contact, ['name' => 'Contato atualizado']);
        $location = $manage->saveLocation($member->user, $customer, $location, ['code' => 'INDEVIDO', 'name' => 'Instalação atualizada', 'type' => 'facility']);
        $this->assertSame('Contato atualizado', $contact->name);
        $this->assertSame('Instalação atualizada', $location->name);
        $this->assertSame('LOC-002', $location->code);
        $manage->changeStatus($member->user, $customer, false, $contact);
        $manage->changeStatus($member->user, $customer, false, $location);
        $manage->changeStatus($member->user, $customer, false);
        $this->assertFalse($customer->fresh()->active);
        $this->assertFalse($contact->fresh()->active);
        $this->assertFalse($location->fresh()->active);
        $manage->changeStatus($member->user, $customer, true);
        $this->assertTrue($customer->fresh()->active);
        $this->assertFalse($location->fresh()->active);
        $manage->changeStatus($member->user, $customer, true, $location);
        $this->assertTrue($location->fresh()->active);
        $this->assertDatabaseHas('activity_logs', ['customer_id' => $customer->id, 'action' => 'customer.deactivated']);
        $this->assertDatabaseHas('activity_logs', ['customer_id' => $customer->id, 'action' => 'customer_location.activated']);
        $this->assertDenied(fn () => $customer->delete());
        $this->assertDenied(fn () => CustomerContact::query()->delete());
        $this->assertDenied(fn () => CustomerLocation::query()->forceDelete());

        try {
            $manage->changeStatus($member->user, $customer, false, $customer->primaryLocation);
            $this->fail('Primary location deactivated.');
        } catch (ValidationException) {
            $this->assertTrue($customer->primaryLocation->fresh()->active);
        }
    }

    public function test_location_type_is_text_and_does_not_trust_browser_classification_or_catalog_ids(): void
    {
        $member = $this->member();
        $manage = app(ManageCustomers::class);
        $customer = $manage->save($member->user, null, ['legal_name' => 'Cliente', 'person_type' => 'company']);
        $location = $manage->saveLocation($member->user, $customer, null, [
            'name' => 'Unidade', 'type' => 'vessel', 'type_name' => '  Terminal   marítimo  ',
        ]);
        $this->assertSame('Terminal marítimo', $location->type_name);
        $this->assertSame('other', $location->type->value);
        foreach (['type_name' => '   ', 'customer_location_type_id' => 999] as $field => $invalid) {
            try {
                $manage->saveLocation($member->user, $customer, $location, [
                    $field => $invalid, 'name' => 'Alteração indevida',
                ] + ['type_name' => 'Fábrica']);
                $this->fail('Invalid installation accepted.');
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey($field, $failure->errors());
            }
        }
        $this->assertSame('Terminal marítimo', $location->fresh()->type_name);
    }

    public function test_invalid_additional_record_rolls_back_entire_creation(): void
    {
        $member = $this->member();
        $locationsBefore = DB::table('customer_locations')->count();
        $manage = app(ManageCustomers::class);
        $data = $this->data();
        $data['new_locations'][] = ['name' => 'Inválida', 'type_name' => str_repeat('A', 161)];
        try {
            $manage->save($member->user, null, $data);
            $this->fail('Invalid location accepted.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('new_locations.1.type_name', $failure->errors());
        }
        $this->assertSame(0, Customer::query()->count());
        $this->assertDatabaseMissing('customer_contacts', ['tenant_id' => $member->tenant_id]);
        $this->assertDatabaseCount('customer_locations', $locationsBefore);
        $this->assertDatabaseMissing('activity_logs', ['tenant_id' => $member->tenant_id, 'subject_type' => 'customer_contact']);
    }

    public function test_customer_codes_are_automatic_and_skip_existing_codes(): void
    {
        $member = $this->member();
        $manage = app(ManageCustomers::class);
        $customer = $manage->save($member->user, null, $this->data('FORGED'));
        $this->assertSame('CLI-001', $customer->internal_code);

        DB::table('customers')->insert([
            'tenant_id' => $customer->tenant_id, 'internal_code' => 'CLI-002',
            'legal_name' => 'Cliente legado', 'person_type' => 'company', 'active' => false,
        ]);
        $next = $manage->save($member->user, null, $this->data('OTHER'));
        $this->assertSame('CLI-003', $next->internal_code);
        $edit = $this->data('FORGED-CODE');
        unset($edit['new_contacts'], $edit['new_locations']);
        $updated = $manage->save($member->user, $customer, $edit);
        $this->assertSame('CLI-001', $updated->internal_code);
        $other = $this->member();
        $this->assertSame('CLI-001', $manage->save($other->user, null, $this->data())->internal_code);
    }

    public function test_location_codes_are_automatic_and_skip_legacy_codes(): void
    {
        $member = $this->member();
        $manage = app(ManageCustomers::class);
        $customer = $manage->save($member->user, null, $this->data());
        $this->assertSame('LOC-001', $customer->primaryLocation->code);
        DB::table('customer_locations')->insert([
            'tenant_id' => $customer->tenant_id, 'customer_id' => $customer->id,
            'code' => 'LOC-003', 'name' => 'Local legado', 'type' => 'site', 'active' => false,
            'type_name' => 'Unidade',
        ]);
        $location = $manage->saveLocation($member->user, $customer, null, ['name' => 'Novo local', 'type' => 'site', 'code' => 'INDEVIDO']);
        $this->assertSame('LOC-004', $location->code);
        $next = $manage->saveLocation($member->user, $customer, null, ['name' => 'Outro local', 'type' => 'site']);
        $this->assertSame('LOC-005', $next->code);
        $other = $manage->save($member->user, null, $this->data('DEMO-02'));
        $this->assertSame('LOC-001', $other->primaryLocation->code);
    }

    public function test_location_allocation_serializes_competing_mysql_connections(): void
    {
        $member = $this->member();
        $manage = app(ManageCustomers::class);
        $customer = $manage->save($member->user, null, $this->data());
        $first = $manage->saveLocation($member->user, $customer, null, ['name' => 'Primeiro local', 'type' => 'site']);
        $this->assertSame('LOC-003', $first->code);

        // The test transaction retains the tenant row lock until rollback.
        // A second MySQL session must wait at the authorization lock before allocating.
        $original = DB::getDefaultConnection();
        $competitor = DB::build(array_replace(DB::connection()->getConfig(), ['name' => 'location_competitor']));
        try {
            $competitor->statement('SET SESSION innodb_lock_wait_timeout = 1');
            DB::setDefaultConnection($competitor->getName());
            try {
                $manage->saveLocation($member->user, $customer, null, ['name' => 'Local concorrente', 'type' => 'site']);
                $this->fail('The competing transaction bypassed the tenant lock.');
            } catch (QueryException $exception) {
                $this->assertSame(1205, (int) $exception->errorInfo[1]);
                $this->assertStringContainsString('for update', strtolower($exception->getSql()));
                $this->assertStringContainsString('tenants', $exception->getSql());
            }
        } finally {
            DB::setDefaultConnection($original);
            DB::purge($competitor->getName());
        }

        $manage->changeStatus($member->user, $customer, false, $first);
        $retry = $manage->saveLocation($member->user, $customer, null, ['name' => 'Local concorrente', 'type' => 'site']);
        $this->assertSame('LOC-004', $retry->code);
        $this->assertSame('LOC-003', $first->fresh()->code);
        $this->assertFalse($first->fresh()->active);
        $this->assertSame(5, $customer->fresh()->next_location_number);
    }

    public function test_permission_and_cross_customer_or_tenant_relationships_are_denied(): void
    {
        $first = $this->member();
        $manage = app(ManageCustomers::class);
        $customer = $manage->save($first->user, null, $this->data());
        $otherCustomer = $manage->save($first->user, null, $this->data('DEMO-02'));
        $contact = $customer->contacts()->sole();
        $location = $customer->locations()->where('code', 'LOC-002')->sole();
        $this->assertDenied(fn () => $manage->saveContact($first->user, $otherCustomer, $contact, ['name' => 'Indevido']));
        $this->assertDenied(fn () => $manage->changeStatus($first->user, $otherCustomer, false, $location));
        $this->assertDenied(fn () => CustomerContact::query()->whereKey($contact->id)->update(['customer_id' => $otherCustomer->id]));
        $contact->customer_id = $otherCustomer->id;
        $this->assertDenied(fn () => $contact->save());

        $second = $this->member();
        $secondCustomer = $manage->save($second->user, null, $this->data());
        $this->assertSame($customer->internal_code, $secondCustomer->internal_code);
        $this->assertSame(1, Customer::query()->count());
        $this->assertDenied(fn () => $manage->save($second->user, $customer, $this->data()));
        $this->assertDenied(fn () => $manage->saveLocation($second->user, $secondCustomer, $location, ['name' => 'Indevido']));

        $unauthorized = TenantMembership::factory()->for($second->tenant)->create();
        $this->activate($unauthorized);
        $this->assertDenied(fn () => $manage->save($unauthorized->user, $secondCustomer, $this->data()));
        $this->assertDenied(fn () => $manage->changeStatus($unauthorized->user, $secondCustomer, false));
    }

    public function test_mysql_composite_constraints_and_private_file_policy(): void
    {
        Storage::fake('private');
        $first = $this->member();
        $manage = app(ManageCustomers::class);
        $a = $manage->save($first->user, null, $this->data());
        $b = $manage->save($first->user, null, $this->data('DEMO-02'));
        $this->roleFor($first, PermissionKey::CompanyManage);
        $file = app(PrivateFiles::class)->upload($first->user, FilePurpose::CompanyLogo, UploadedFile::fake()->image('demo.png'));
        $second = $this->member();
        $c = $manage->save($second->user, null, $this->data());

        $invalidOperations = [
            fn () => DB::table('customers')->where('id', $a->id)->update(['primary_location_id' => $b->primary_location_id]),
            fn () => DB::table('customers')->where('id', $a->id)->update(['primary_location_id' => $c->primary_location_id]),
            fn () => DB::table('customer_contacts')->insert(['tenant_id' => $first->tenant_id, 'customer_id' => $c->id, 'name' => 'Indevido']),
            fn () => DB::table('customer_locations')->insert(['tenant_id' => $first->tenant_id, 'customer_id' => $c->id, 'code' => 'X', 'name' => 'Indevido', 'type' => 'site']),
            fn () => DB::table('customer_locations')->insert(['tenant_id' => $first->tenant_id, 'customer_id' => $a->id, 'code' => 'LOC-001', 'name' => 'Código duplicado', 'type' => 'site']),
            fn () => DB::table('stored_files')->where('id', $file->id)->update(['customer_id' => $c->id]),
            fn () => DB::table('activity_logs')->where('customer_id', $a->id)->update(['customer_id' => $c->id]),
            fn () => DB::table('customers')->where('id', $b->id)->update(['internal_code' => $a->internal_code]),
        ];
        foreach ($invalidOperations as $operation) {
            try {
                $operation();
                $this->fail('Composite constraint was bypassed.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }

        DB::table('stored_files')->where('id', $file->id)->update(['customer_id' => $a->id]);
        $this->activate($first);
        $this->assertDatabaseHas('stored_files', ['id' => $file->id, 'customer_id' => $a->id]);
        $this->assertDenied(fn () => app(PrivateFiles::class)->read($first->user, $file->identifier));
    }
}
