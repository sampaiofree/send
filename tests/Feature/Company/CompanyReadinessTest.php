<?php

namespace Tests\Feature\Company;

use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Proposals\SaveProposalDraft;
use App\Enums\PermissionKey;
use App\Models\AssetType;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Services\Company\CompanyReadiness;
use App\Services\Numbering\NumberingDefaults;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Authorization\AuthorizationTestCase;

class CompanyReadinessTest extends AuthorizationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.private_disk' => 'private']);
        Storage::fake('private');
    }

    private function member(array $changes = []): TenantMembership
    {
        $tenant = Tenant::factory()->create($changes + [
            'setup_required_since' => now(),
            'service_case_format' => NumberingDefaults::SERVICE_CASE,
            'numbering_confirmed_at' => now(),
            'legal_name' => 'Laboratório Exemplo', 'tax_id' => '12345678000195',
            'email' => 'contato@example.test', 'phone' => '1133334444',
            'address' => [
                'street' => 'Praça da Sé', 'number' => '1', 'district' => 'Sé', 'city' => 'São Paulo',
                'state' => 'SP', 'postal_code' => '01001000', 'country' => 'Brasil',
            ],
        ]);
        $member = TenantMembership::factory()->for($tenant)->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage,
            PermissionKey::CustomerRequestsConvert, PermissionKey::ProposalsManage, PermissionKey::CustomersManage);

        return $member;
    }

    private function customer(TenantMembership $member): array
    {
        $customer = app(ManageCustomers::class)->save($member->user, null, [
            'person_type' => 'company', 'legal_name' => 'Cliente fictício',
            'new_contacts' => [['name' => 'Solicitante fictício']],
        ]);

        return ['customer_id' => $customer->id, 'customer_contact_id' => $customer->contacts()->sole()->id];
    }

    private function service(bool $requiresAsset = false, string $mode = 'all'): Service
    {
        return Service::factory()->create([
            'active' => true, 'execution_modes' => 'field', 'default_classification' => 'non_accredited',
            'requires_asset' => $requiresAsset, 'compatibility_mode' => $mode,
        ]);
    }

    private function blocked(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Started a new case without completing company setup.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('setup', $failure->errors());
        }
    }

    public function test_only_required_company_fields_are_revalidated_without_legacy_exceptions(): void
    {
        $tenant = $this->member()->tenant;
        $readiness = app(CompanyReadiness::class);
        $this->assertTrue($readiness->required());
        $this->assertTrue($readiness->steps()['company']);
        $valid = $tenant->only('tax_id', 'phone', 'email', 'address');
        foreach ([
            ['tax_id' => '12345678000190'], ['email' => 'teste@localhost'], ['phone' => '123'],
            ['address' => ['postal_code' => '01001']], ['address' => ['district' => '   ']],
            ['address' => ['city' => 'Rio de Janeiro']], ['address' => ['country' => '']],
        ] as $invalid) {
            $tenant->forceFill(array_replace_recursive($valid, $invalid))->saveOrFail();
            $readiness->forget();
            $this->assertFalse($readiness->steps()['company']);
        }
    }

    public function test_catalog_needs_one_usable_service_in_the_current_tenant(): void
    {
        $first = $this->member();
        $readiness = app(CompanyReadiness::class);
        $this->assertFalse($readiness->steps()['services']);
        $specific = $this->service(true, 'specific');
        $type = new AssetType(['name' => 'Tipo fictício', 'active' => true]);
        $type->code = 'TYPE-'.Str::uuid();
        $type->saveOrFail();
        $readiness->forget();
        $this->assertFalse($readiness->steps()['equipment']);
        $specific->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $readiness->forget();
        $this->assertTrue($readiness->canStart());

        $second = $this->member();
        $all = $this->service(true);
        $this->assertTrue($readiness->canStart());
        $readiness->assertCanStart();
        $all->update(['active' => false]);
        $independent = $this->service();
        $readiness->forget();
        $this->assertTrue($readiness->canStart());

        $independent->category->update(['active' => false]);
        $readiness->forget();
        $this->assertFalse($readiness->canStart());
        $this->activate($first);
        $type->update(['active' => false]);
        $this->assertFalse($readiness->canStart());
        $this->activate($second);
        $this->assertFalse($readiness->canStart());
    }

    public function test_incomplete_setup_cannot_consume_a_number_through_any_creation_shortcut(): void
    {
        $member = $this->member(['numbering_confirmed_at' => null]);
        $actor = $member->user;
        $input = $this->customer($member) + ['items' => [['service_id' => $this->service()->id, 'quantity' => 1]]];
        $key = (string) Str::uuid();
        $requests = app(ManageCustomerRequests::class);
        $this->assertFalse(app(CompanyReadiness::class)->steps()['numbering']);
        $this->blocked(fn () => $requests->startCase($actor, $input, $key));
        $this->blocked(fn () => $requests->save($actor, $input));
        $this->blocked(fn () => app(ConvertCustomerRequest::class)->saveAndGenerate($actor, $input, null, null, $key));
        $this->blocked(fn () => app(SaveProposalDraft::class)->execute($actor, $input + ['registration_key' => $key]));
        $this->assertFalse(CustomerRequest::query()->exists());
        $this->assertFalse(Proposal::query()->exists());
        $this->assertFalse(ServiceCase::query()->exists());
        $this->assertDatabaseMissing('service_case_counters', ['tenant_id' => $member->tenant_id]);
    }

    public function test_remote_storage_requires_a_successful_check_before_the_first_case(): void
    {
        $member = $this->member();
        $customer = $this->customer($member);
        $this->service();
        config(['filesystems.private_disk' => 'r2']);
        $readiness = app(CompanyReadiness::class);
        $this->assertFalse($readiness->steps()['storage']);
        $this->assertFalse($readiness->canStart());
        $this->blocked(fn () => app(ManageCustomerRequests::class)->startCase($member->user, $customer, (string) Str::uuid()));
    }

    public function test_write_rechecks_setup_without_blocking_retries_or_existing_cases(): void
    {
        $member = $this->member();
        $actor = $member->user;
        $customer = $this->customer($member);
        $input = $customer + ['registration_key' => (string) Str::uuid(), 'items' => [[
            'service_id' => $this->service()->id, 'quantity' => '1', 'unit_price' => '100.00', 'planned_mode' => 'field',
        ]]];
        $requests = app(ManageCustomerRequests::class);
        $proposals = app(SaveProposalDraft::class);
        $key = (string) Str::uuid();
        $request = $requests->startCase($actor, $customer, $key);
        $proposal = $proposals->execute($actor, $input);
        $this->assertTrue(app(CompanyReadiness::class)->canStart());

        $member->tenant->update(['phone' => null]);
        $this->blocked(fn () => $requests->startCase($actor, $customer, (string) Str::uuid()));
        $this->blocked(fn () => $proposals->execute($actor, ['registration_key' => (string) Str::uuid()] + $input));
        $this->assertSame($request->id, $requests->startCase($actor, $customer, $key)->id);
        $this->assertSame($proposal->id, $proposals->execute($actor, $input)->id);
        $edited = $requests->saveCaseDetails($actor, $request, $request->version, $customer + ['notes' => 'Histórico mantido']);
        $this->assertSame('Histórico mantido', $edited->notes);
        $this->assertSame(2, ServiceCase::query()->count());
    }

    public function test_old_companies_remain_operational_and_user_permissions_are_still_required(): void
    {
        $member = $this->member(['setup_required_since' => null, 'numbering_confirmed_at' => null, 'tax_id' => null]);
        $customer = $this->customer($member);
        $readiness = app(CompanyReadiness::class);
        $this->assertFalse($readiness->required());
        $this->assertTrue($readiness->canStart());
        $requests = app(ManageCustomerRequests::class);
        $requests->startCase($member->user, $customer, (string) Str::uuid());
        $this->assertSame('1', ServiceCase::sole()->display_number);

        $limited = TenantMembership::factory()->for($member->tenant)->create();
        $this->activate($limited);
        $this->assertDenied(fn () => $requests->startCase($limited->user, $customer, (string) Str::uuid()));
    }
}
