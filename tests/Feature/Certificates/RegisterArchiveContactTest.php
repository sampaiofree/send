<?php

namespace Tests\Feature\Certificates;

use App\Actions\Certificates\RegisterArchiveContact;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Portal\CertificateAccess;
use App\Enums\PermissionKey;
use App\Models\Customer;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Authorization\AuthorizationTestCase;

class RegisterArchiveContactTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private Customer $customer;

    private string $snapshot;

    private const array CONTACT = ['name' => 'Ana', 'email' => ' ANA@Example.Test '];

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = TenantMembership::factory()->create();
        $this->activate($this->member);
        $this->roleFor($this->member, PermissionKey::CustomersManage, PermissionKey::CertificatesImportExisting);
        $this->customer = app(ManageCustomers::class)->save($this->member->user, null, ['person_type' => 'company', 'legal_name' => 'Acervo fictício']);
        $this->snapshot = $this->state()['snapshot'];
    }

    private function state(): array
    {
        return app(CertificateAccess::class)->archiveContacts($this->member->user, $this->customer->id);
    }

    private function register(array $data, ?string $snapshot = null): array
    {
        return app(RegisterArchiveContact::class)->execute($this->member->user, $this->customer->id, $snapshot ?? $this->snapshot, $data);
    }

    public function test_registration_creates_a_restricted_contact_without_access_and_refreshes_only_the_expected_snapshot(): void
    {
        $result = $this->register(self::CONTACT + [
            'phones' => [['country' => 'BR', 'number' => '11998765432'], ['country' => 'BR', 'number' => '11998765433']],
            'customer_id' => -1, 'tenant_id' => -1, 'portal_full_access' => true, 'notify' => true, 'position' => 'ignorado',
        ]);
        $contact = $result['contact'];
        $state = $this->state();
        $this->assertNotSame($this->snapshot, $result['snapshot']);
        $this->assertSame($state['snapshot'], $result['snapshot']);
        $this->assertSame($this->member->tenant_id, $contact->tenant_id);
        $this->assertSame($this->customer->id, $contact->customer_id);
        $this->assertSame('ana@example.test', $contact->email);
        $this->assertNull($contact->position);
        $this->assertFalse((bool) $contact->portal_full_access);
        $this->assertTrue($state['restricted']->has($contact->id));
        $this->assertSame(['5511998765432', '5511998765433'], array_column($contact->phones, 'number'));
        $this->assertCount(2, $state['phones'][$contact->id]);
        $this->assertFalse(User::where('email', $contact->email)->exists());
        foreach (['customer_portal_users', 'customer_portal_invites', 'portal_certificate_grants', 'portal_certificate_deliveries'] as $table) {
            $this->assertDatabaseMissing($table, ['tenant_id' => $this->member->tenant_id, 'customer_contact_id' => $contact->id]);
        }
        $this->assertDatabaseHas('activity_logs', ['tenant_id' => $this->member->tenant_id,
            'action' => 'customer_contact.created', 'subject_id' => $contact->id, 'customer_id' => $this->customer->id]);
    }

    #[TestWith(['name', ['name' => '   ']])]
    #[TestWith(['email', ['email' => null]])]
    #[TestWith(['email', ['email' => 'ana@invalid']])]
    #[TestWith(['phones.0.number', ['phones' => [['country' => 'BR', 'number' => '123']]]])]
    public function test_invalid_contact_fields_are_not_saved(string $field, array $data): void
    {
        $this->assertInvalid($field, fn () => $this->register($data + self::CONTACT));
        $this->assertFalse($this->customer->contacts()->exists());
    }

    public function test_rejects_duplicate_email_even_for_an_inactive_contact_and_stale_or_replayed_snapshot(): void
    {
        $result = $this->register(self::CONTACT);
        $this->assertInvalid('snapshot', fn () => $this->register(['email' => 'other@example.test'] + self::CONTACT));
        $this->assertInvalid('email', fn () => $this->register(['email' => 'Ana@example.TEST'] + self::CONTACT, $result['snapshot']));
        app(ManageCustomers::class)->changeStatus($this->member->user, $this->customer, false, $result['contact']);
        $this->assertInvalid('email', fn () => $this->register(self::CONTACT, $this->state()['snapshot']));
        $this->assertSame(1, $this->customer->contacts()->count());
    }

    public function test_both_permissions_are_required_and_the_customer_must_be_active_in_the_same_tenant(): void
    {
        foreach ([PermissionKey::CustomersManage, PermissionKey::CertificatesImportExisting] as $permission) {
            $staff = TenantMembership::factory()->for($this->member->tenant)->create();
            $this->activate($staff);
            $this->roleFor($staff, $permission);
            $this->assertDenied(fn () => app(RegisterArchiveContact::class)->execute($staff->user, $this->customer->id, $this->snapshot, self::CONTACT));
        }
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::CustomersManage, PermissionKey::CertificatesImportExisting);
        $this->assertInvalid('customer_id', fn () => app(RegisterArchiveContact::class)->execute($other->user, $this->customer->id, $this->snapshot, self::CONTACT));
        $this->activate($this->member);
        app(ManageCustomers::class)->changeStatus($this->member->user, $this->customer, false);
        $this->assertInvalid('customer_id', fn () => $this->register(self::CONTACT));
        $this->assertFalse($this->customer->contacts()->exists());
    }

    private function assertInvalid(string $field, callable $action): void
    {
        try {
            $action();
            $this->fail('Cadastro indevido');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey($field, $error->errors());
        }
    }
}
