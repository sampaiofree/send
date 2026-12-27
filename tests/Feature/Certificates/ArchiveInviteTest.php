<?php

namespace Tests\Feature\Certificates;

use App\Actions\Certificates\ImportExistingCertificate;
use App\Actions\Certificates\RegisterArchiveContact;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Actions\Portal\CertificateAccess;
use App\Actions\Portal\ClaimCustomerPortalInvite;
use App\Actions\Portal\ManageCustomerPortal;
use App\Enums\DocumentType;
use App\Enums\PermissionKey;
use App\Jobs\DeliverCertificate;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\Role;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Authorization\AuthorizationTestCase;

class ArchiveInviteTest extends AuthorizationTestCase
{
    private TenantMembership $manager;

    private TenantMembership $importer;

    private Role $role;

    private Customer $customer;

    private CustomerContact $contact;

    private string $snapshot;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Queue::fake();
        $this->manager = TenantMembership::factory()->create();
        $this->activate($this->manager);
        $this->roleFor($this->manager, PermissionKey::CustomersManage, PermissionKey::NumberingManage,
            PermissionKey::CertificatesPublish, PermissionKey::CertificatesImportExisting);
        $actor = $this->manager->user;
        app(ConfigureDocumentNumbering::class)->execute($actor, DocumentType::Certificate, ['default' => NumberingDefaults::format(DocumentType::Certificate)]);
        $this->customer = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Cliente do acervo']);
        $before = app(CertificateAccess::class)->archiveContacts($actor, $this->customer->id);
        $created = app(RegisterArchiveContact::class)->execute($actor, $this->customer->id, $before['snapshot'],
            ['name' => 'Ana', 'email' => Str::lower(Str::random(16)).'@example.test']);
        $this->contact = $created['contact'];
        $this->snapshot = $created['snapshot'];
        $this->importer = TenantMembership::factory()->for($this->manager->tenant)->create();
        $this->activate($this->importer);
        $this->role = $this->roleFor($this->importer, PermissionKey::CertificatesImportExisting);
    }

    private function data(string $revision = '1'): array
    {
        $bytes = file_get_contents(base_path('tests/Fixtures/documents/archive-signed-test.pdf'));

        return ['pdf' => UploadedFile::fake()->createWithContent('teste.pdf', $revision === '1' ? $bytes : $bytes."\n"),
            'customer_id' => $this->customer->id, 'number' => 'ARQ-0045/2025', 'issue_date' => '2025-01-01',
            'revision' => $revision, 'classification' => 'accredited'];
    }

    private function deliver(): array
    {
        $mail = $this->captureCompanyMail();
        $revision = app(ImportExistingCertificate::class)->execute($this->importer->user, $this->data() + [
            'authorized' => [$this->contact->id], 'notify' => true, 'snapshot' => $this->snapshot,
        ]);
        $delivery = DB::table('portal_certificate_deliveries')->where('tenant_id', $this->importer->tenant_id)
            ->where('certificate_revision_id', $revision->id)->sole();
        app()->call([new DeliverCertificate($this->importer->tenant_id, $this->importer->user_id, $delivery->id), 'handle']);
        $this->assertSame($delivery->id, $this->customer->portalInvites()->sole()->archive_delivery_id);
        $message = $mail->messages()->sole()->getOriginalMessage();
        $this->assertSame(1, preg_match('/#([a-f0-9]{64})"/', $message->getHtmlBody(), $match));

        return [$revision, $match[1]];
    }

    private function claim(string $token): void
    {
        app(TenantContext::class)->clear();
        app(ClaimCustomerPortalInvite::class)->execute($this->importer->tenant, $token, $this->contact->email, 'SenhaFicticia#2026');
    }

    public function test_a_restricted_contact_can_activate_after_initial_delivery_by_an_importer_only(): void
    {
        [, $token] = $this->deliver();
        $this->claim($token);
        $this->assertDatabaseHas('customer_portal_users', ['tenant_id' => $this->importer->tenant_id, 'customer_id' => $this->customer->id,
            'customer_contact_id' => $this->contact->id, 'status' => 'active']);
        $this->assertDatabaseHas('customer_contacts', ['id' => $this->contact->id, 'portal_full_access' => false]);
        $this->expectException(ValidationException::class);
        $this->claim($token);
    }

    #[TestWith(['permission'])]
    #[TestWith(['revision'])]
    #[TestWith(['hold'])]
    #[TestWith(['remove'])]
    #[TestWith(['full'])]
    public function test_initial_delivery_cannot_bypass_a_later_change_in_authority_or_access(string $change): void
    {
        [$revision, $token] = $this->deliver();
        if ($change === 'permission') {
            $this->role->update(['active' => false]);
        } elseif ($change === 'revision') {
            app(ImportExistingCertificate::class)->execute($this->importer->user, $this->data('2') + ['expected_revision_id' => $revision->id]);
        } else {
            $this->activate($this->manager);
            $actor = $this->manager->user;
            if ($change === 'full') {
                app(ManageCustomerPortal::class)->scope($actor, $this->customer, $this->contact, true, $this->contact->portal_version);
            } else {
                $access = app(CertificateAccess::class);
                $snapshot = $access->state($actor, $revision->certificate)['snapshot'];
                $access->change($actor, [$revision->certificate_id => $snapshot], $change, $change === 'remove' ? [$this->contact->id] : []);
            }
        }
        try {
            $this->claim($token);
            $this->fail('Convite desatualizado aceito');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('invite', $failure->errors());
        }
        $this->assertFalse(User::where('email', $this->contact->email)->exists());
        $this->assertDatabaseMissing('customer_portal_users', ['customer_contact_id' => $this->contact->id]);
    }

    public function test_an_unrelated_manual_invite_does_not_inherit_access_from_an_earlier_archive_delivery(): void
    {
        $this->deliver();
        $temporary = $this->roleFor($this->importer, PermissionKey::CustomersManage);
        $url = app(ManageCustomerPortal::class)->issue($this->importer->user, $this->customer, $this->contact);
        $this->assertNull($this->customer->portalInvites()->whereNull('revoked_at')->sole()->archive_delivery_id);
        $temporary->update(['active' => false]);
        $this->expectException(ValidationException::class);
        $this->claim(parse_url($url, PHP_URL_FRAGMENT));
    }

    public function test_delivery_constraint_rejects_an_invitation_for_another_contact_in_the_same_customer(): void
    {
        $this->deliver();
        $other = $this->customer->contacts()->create(['name' => 'Outro', 'email' => 'outro@example.test']);
        try {
            $this->customer->portalInvites()->toBase()->update(['customer_contact_id' => $other->id]);
            $this->fail('A entrega deveria pertencer ao mesmo contato');
        } catch (QueryException $failure) {
            $this->assertSame(1452, $failure->errorInfo[1]);
            $this->assertStringContainsString('portal_archive_invite_delivery', $failure->getMessage());
        }
    }
}
