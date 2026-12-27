<?php

namespace Tests\Feature\Certificates;

use App\Actions\Certificates\ImportExistingCertificate;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Integrations\SaveMessageTemplate;
use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Actions\Portal\CertificateAccess;
use App\Actions\Portal\ClaimCustomerPortalInvite;
use App\Actions\Portal\ManageCustomerPortal;
use App\Actions\Portal\SendCertificate;
use App\Enums\DeliveryStatus;
use App\Enums\DocumentType;
use App\Enums\MessageEvent;
use App\Enums\PermissionKey;
use App\Filament\Resources\CertificateResource\Pages\ListCertificates;
use App\Jobs\DeliverCertificate;
use App\Models\Customer;
use App\Models\DocumentNumber;
use App\Models\TenantIntegration;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Integrations\CommercialChait;
use App\Services\Integrations\ProbeProcess;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Portal\CertificateWhatsApp;
use App\Services\Portal\PortalAccess;
use App\Services\Portal\PortalCertificates;
use App\Services\Portal\PortalDownloadBatches;
use Filament\Facades\Filament;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\FakeR2;

class ArchivePortalTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private Customer $customer;

    private string $bytes;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Queue::fake();
        $this->member = $member = TenantMembership::factory()->create();
        $member->tenant->update(['slug' => 'empresa-'.Str::lower(Str::random(12))]);
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomersManage, PermissionKey::NumberingManage, PermissionKey::CertificatesPublish, PermissionKey::CertificatesImportExisting);
        app(ConfigureDocumentNumbering::class)->execute($member->user, DocumentType::Certificate, ['default' => NumberingDefaults::format(DocumentType::Certificate)]);
        $this->customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Acervo fictício']);
        $this->bytes = file_get_contents(base_path('tests/Fixtures/documents/archive-signed-test.pdf'));
    }

    private function data(): array
    {
        return ['pdf' => UploadedFile::fake()->createWithContent('teste.pdf', $this->bytes), 'customer_id' => $this->customer->id,
            'number' => 'ARQ-0045/2025', 'issue_date' => '2025-01-01', 'revision' => '002', 'classification' => 'accredited'];
    }

    private function snapshot(?TenantMembership $member = null): string
    {
        return app(CertificateAccess::class)->archiveContacts(($member ?? $this->member)->user, $this->customer->id)['snapshot'];
    }

    public function test_both_channels_use_the_same_requested_version_even_if_the_model_changes_before_delivery(): void
    {
        [$contact] = $this->whatsAppContact();
        $this->roleFor($this->member, PermissionKey::MessageTemplatesManage);
        $mailer = $this->captureCompanyMail();
        $save = app(SaveMessageTemplate::class);
        $event = MessageEvent::Certificate;
        $save->execute($event, 1, ['subject' => 'Aviso para {nome}', 'body' => 'Olá {nome}, consulte o portal {link_portal}']);
        $tenant = $this->member->tenant;
        $url = 'https://localhost'.route('portal.login', ['tenant' => $tenant->slug], false);
        $this->mock(ProbeProcess::class)->shouldReceive('run')->once()->andReturn('["8.8.8.8"]');
        $this->mock(CommercialChait::class)->shouldReceive('send')->once()->withArgs(function ($webhook, $ip, $uuid, $data) use ($url) {
            $this->assertSame('Olá Ana, consulte o portal '.$url, $data['body']);

            return true;
        })->andReturn([DeliveryStatus::Processed, null]);
        $revision = app(ImportExistingCertificate::class)->execute($this->member->user, $this->data() + [
            'authorized' => [$contact->id], 'notify' => true, 'snapshot' => $this->snapshot(),
            'notify_whatsapp' => true, 'chait_confirm' => true,
        ]);
        $save->execute($event, 2, $event->defaults());
        $rows = DB::table('portal_certificate_deliveries')->where('tenant_id', $tenant->id)
            ->where('certificate_revision_id', $revision->id)->get();
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame(2, $row->template_version);
            app()->call([new DeliverCertificate($tenant->id, $this->member->user_id, $row->id), 'handle']);
        }
        $mail = $mailer->messages()->sole()->getOriginalMessage();
        $this->assertSame('Aviso para Ana', $mail->getSubject());
        $this->assertStringContainsString('Olá Ana, consulte o portal '.$url, $mail->getTextBody());
        $this->assertStringContainsString('Olá Ana, consulte o portal', $mail->getHtmlBody());
        $this->assertStringContainsString('href="'.$url.'"', $mail->getHtmlBody());
        $this->assertStringNotContainsString($revision->finalPdf->identifier, $mail->toString());
        $this->assertEmpty($mail->getAttachments());
    }

    public function test_cross_tenant_customer_and_unrelated_contacts_cannot_receive_the_pdf(): void
    {
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::CustomersManage);
        $customer = app(ManageCustomers::class)->save($other->user, null, ['person_type' => 'company', 'legal_name' => 'Outro laboratório']);
        $contact = $customer->contacts()->create(['name' => 'Outra empresa', 'email' => 'outro@example.test']);
        $this->activate($this->member);
        foreach (['customer_id' => $customer->id, 'authorized' => [$contact->id], 'recipients' => [$contact->id]] as $field => $value) {
            try {
                app(ImportExistingCertificate::class)->execute($this->member->user, [$field => $value, 'notify' => $field === 'recipients'] + $this->data());
                $this->fail('Importação indevida');
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey($field === 'recipients' ? 'authorized' : $field, $failure->errors());
            }
        }
        $this->assertSame([], Storage::disk('private')->allFiles());
        $this->assertFalse(DocumentNumber::query()->exists());
    }

    public function test_portal_bulk_access_with_customer_filter_and_mixed_selection(): void
    {
        $actor = $this->member->user;
        $other = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente']);
        $contact = $this->customer->contacts()->create(['name' => 'Ana', 'email' => 'ana@example.test']);
        $import = app(ImportExistingCertificate::class);
        $first = $import->execute($actor, $this->data())->certificate;
        $this->bytes .= "\n";
        $held = $import->execute($actor, ['number' => 'ARQ-0046/2025', 'available' => false] + $this->data())->certificate;
        $this->bytes .= "\n";
        $outside = $import->execute($actor, ['number' => 'ARQ-0047/2025', 'customer_id' => $other->id] + $this->data())->certificate;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        Livewire::test(ListCertificates::class)
            ->mountTableBulkAction('portal_add', [$first, $outside])
            ->assertMountedActionModalSee('Há clientes diferentes na seleção.');
        Livewire::test(ListCertificates::class)
            ->filterTable('customer_id', $this->customer->id)
            ->assertCanSeeTableRecords([$first, $held])
            ->assertCanNotSeeTableRecords([$outside])
            ->assertTableColumnStateSet('workflow_status', ['Publicado', 'Disponível no portal'], $first)
            ->assertTableColumnStateSet('workflow_status', ['Publicado', 'Retido no portal'], $held)
            ->callTableBulkAction('portal_add', [$first, $held], ['authorized' => [$contact->id]])
            ->assertHasNoTableBulkActionErrors();
        $access = app(CertificateAccess::class);
        $this->assertSame([$contact->id], $access->state($actor, $first)['granted']);
        $this->assertSame([$contact->id], $access->state($actor, $held)['granted']);
        $this->assertFalse($access->state($actor, $held)['available']);
        $this->assertSame([], $access->state($actor, $outside)['granted']);
    }

    private function whatsAppContact(bool $activate = true): array
    {
        config(['services.chait.allowed_hosts' => ['hooks.example.com']]);
        $now = now();
        $integration = new TenantIntegration;
        $integration->forceFill(['channel' => 'chait', 'configuration' => ['webhook_url' => 'https://hooks.example.com/webhooks/'.str_repeat('b', 64)], 'enabled' => true, 'verified_at' => $now, 'last_test_at' => $now, 'last_test_result' => 'success'])->save();
        $actor = $this->member->user;
        $tenant = $this->member->tenant;
        $contact = $this->customer->contacts()->create(['name' => 'Ana', 'email' => Str::lower(Str::random(16)).'@example.test', 'phones' => [['country' => 'BR', 'number' => '5511998765432']]])->refresh();
        if ($activate) {
            $token = parse_url(app(ManageCustomerPortal::class)->issue($actor, $this->customer, $contact), PHP_URL_FRAGMENT);
            app(ClaimCustomerPortalInvite::class)->execute($tenant, $token, $contact->email, 'SenhaFicticia#2026');
            $this->activate($this->member);
        }
        $key = array_key_first(CertificateWhatsApp::options(collect([$contact->id => $contact])));
        $this->assertNotNull($key);

        return [$contact, $key, $integration];
    }

    #[TestWith(['initial'])]
    #[TestWith(['later'])]
    #[TestWith(['both'])]
    #[TestWith(['admin_email'])]
    public function test_whatsapp_before_activation_sends_only_a_login_notice_without_granting_an_account(string $mode): void
    {
        [$contact, $key] = $this->whatsAppContact(false);
        $member = $this->member;
        if ($mode === 'admin_email') {
            User::factory()->create(['email' => $contact->email, 'is_platform_admin' => true]);
        }
        if ($mode === 'initial') {
            app(ManageCustomerPortal::class)->scope($member->user, $this->customer, $contact, true, $contact->portal_version);
            $member = TenantMembership::factory()->for($member->tenant)->create();
            $this->roleFor($member, PermissionKey::CertificatesImportExisting);
            $this->activate($member);
        }
        $this->captureCompanyMail();
        $this->mock(ProbeProcess::class)->shouldReceive('run')->once()->andReturn('["8.8.8.8"]');
        $this->mock(CommercialChait::class)->shouldReceive('send')->once()->withArgs(function ($webhook, $ip, $uuid, $data) use ($member) {
            $this->assertEqualsCanonicalizing(['name', 'address', 'body'], array_keys($data));
            $this->assertSame('5511998765432', $data['address']);
            $this->assertStringContainsString('https://localhost'.route('portal.login', ['tenant' => $member->tenant->slug], false), $data['body']);
            foreach (['ARQ-0045', '.pdf', '#', 'activate', 'certificate-verification', 'private-files'] as $private) {
                $this->assertStringNotContainsString($private, $data['body']);
            }

            return true;
        })->andReturn([DeliveryStatus::Processed, null]);
        $revision = app(ImportExistingCertificate::class)->execute($member->user, $this->data() + [
            'authorized' => [$contact->id], 'snapshot' => $this->snapshot($member), 'notify' => $mode === 'both',
            'notify_whatsapp' => $mode !== 'later', 'chait_confirm' => $mode !== 'later',
        ]);
        if ($mode === 'later') {
            app(SendCertificate::class)->whatsApp($member->user, $revision, [$key], (string) Str::uuid(), true);
        }
        $rows = DB::table('portal_certificate_deliveries')->where('certificate_id', $revision->certificate_id);
        $send = fn ($row) => app()->call([new DeliverCertificate($member->tenant_id, $member->user_id, $row->id), 'handle']);
        if ($mode === 'both') {
            $send((clone $rows)->where('channel', 'email')->sole());
            $this->assertSame(1, $this->customer->portalInvites()->whereNull('claimed_at')->whereNull('revoked_at')->count());
        }
        $row = $rows->where('channel', 'chait')->sole();
        $send($row);
        $this->assertSame('chait_processed', $rows->sole()->status);
        $this->assertSame($mode === 'both' ? 1 : 0, $this->customer->portalInvites()->count());
        $this->assertFalse($this->customer->portalUsers()->exists());
        $this->assertSame($mode === 'admin_email', User::where('email', $contact->email)->exists());
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_corrected_email_preserves_resend_and_consent_without_reactivating_old_login(bool $returnToOriginal): void
    {
        [$contact, $key] = $this->whatsAppContact();
        $member = $this->member;
        $actor = $member->user;
        $mail = $this->captureCompanyMail();
        $revision = app(ImportExistingCertificate::class)->execute($actor, $this->data() + [
            'authorized' => [$contact->id], 'snapshot' => $this->snapshot(), 'notify' => true,
        ]);
        $rows = DB::table('portal_certificate_deliveries')->where('certificate_id', $revision->certificate_id);
        $old = $rows->sole();
        $edit = fn ($email) => app(ManageCustomers::class)->saveContact($actor, $this->customer, $contact, ['name' => $contact->name, 'email' => $email]);
        $current = $edit('corrigido@example.test');
        if ($returnToOriginal) {
            $current = $edit($contact->email);
        }
        $send = fn ($row) => app()->call([new DeliverCertificate($member->tenant_id, $actor->id, $row->id), 'handle']);
        $send($old);
        $this->assertSame('suppressed', $rows->sole()->status);
        $this->assertCount(0, $mail->messages());
        $this->assertFalse($this->customer->portalUsers()->where('status', 'active')->exists());
        $state = app(CertificateAccess::class)->archiveContacts($actor, $this->customer->id);
        $this->assertTrue($state['active']->isEmpty());
        $this->assertSame([$key], array_keys($state['phones'][$contact->id]));

        $this->mock(ProbeProcess::class)->shouldReceive('run')->once()->andReturn('["8.8.8.8"]');
        $this->mock(CommercialChait::class)->shouldReceive('send')->once()->andReturn([DeliveryStatus::Processed, null]);
        $resend = app(SendCertificate::class);
        $resend->execute($actor, $revision, [$contact->id], (string) Str::uuid());
        $resend->whatsApp($actor, $revision, [$key], (string) Str::uuid(), true);
        $rows->where('id', '<>', $old->id)->orderBy('channel')->get()->each($send);
        $this->assertSame(['chait_processed', 'accepted'], $rows->pluck('status')->all());
        $this->assertSame($current->email, $mail->messages()->sole()->getOriginalMessage()->getTo()[0]->getAddress());
        $this->assertFalse($this->customer->portalUsers()->where('status', 'active')->exists());
    }

    public function test_import_permission_allows_one_initial_notice_per_selected_channel_only(): void
    {
        [$contact, $key] = $this->whatsAppContact();
        $member = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($member, PermissionKey::CertificatesImportExisting);
        $this->activate($member);
        $this->captureCompanyMail();
        $this->mock(ProbeProcess::class)->shouldReceive('run')->once()->andReturn('["8.8.8.8"]');
        $this->mock(CommercialChait::class)->shouldReceive('send')->once()->andReturn([DeliveryStatus::Processed, null]);
        $payload = ['authorized' => [$contact->id], 'notify' => true, 'snapshot' => $this->snapshot($member),
            'notify_whatsapp' => true, 'chait_confirm' => true];
        $action = app(ImportExistingCertificate::class);
        $revision = $action->execute($member->user, $payload + $this->data());
        $rows = DB::table('portal_certificate_deliveries')->where('certificate_id', $revision->certificate_id);
        $channels = $rows->get()->keyBy('channel');
        $this->assertCount(2, $channels);
        $this->assertSame($channels['email']->operation_uuid, $channels['chait']->operation_uuid);
        $this->assertNull($channels['email']->phone_key);
        $this->assertSame($key, $channels['chait']->phone_key);
        foreach ($channels as $row) {
            $this->assertTrue((bool) $row->initial_import);
            $job = new DeliverCertificate($member->tenant_id, $member->user_id, $row->id);
            app()->call([$job, 'handle']);
            app()->call([$job, 'handle']);
        }
        $this->assertSame(['chait_processed', 'accepted'], $rows->orderBy('channel')->pluck('status')->all());
        $action->execute($member->user, ['expected_revision_id' => $revision->id, 'revision' => '03'] + $payload + $this->data());
        $this->assertSame(2, $rows->count());
        $this->assertDenied(fn () => app(SendCertificate::class)->whatsApp($member->user, $revision->certificate->publishedRevision, [$key], (string) Str::uuid(), true));
    }

    public function test_disabled_account_cannot_receive_an_initial_notification_even_without_a_portal_link(): void
    {
        [$contact] = $this->whatsAppContact(false);
        User::factory()->create(['email' => $contact->email, 'disabled_at' => now()]);
        $state = app(CertificateAccess::class)->archiveContacts($this->member->user, $this->customer->id);
        $this->assertSame([$contact->id], $state['blocked']->all());
        $this->assertEmpty($state['phones']);
        $this->assertFalse($this->customer->portalUsers()->exists());
        $this->expectException(ValidationException::class);
        app(ImportExistingCertificate::class)->execute($this->member->user, $this->data() + [
            'authorized' => [$contact->id], 'snapshot' => $state['snapshot'], 'notify_whatsapp' => true, 'chait_confirm' => true,
        ]);
    }

    public function test_selection_determines_both_channels_and_only_restricted_contacts_get_grants(): void
    {
        [$active] = $this->whatsAppContact();
        $actor = $this->member->user;
        $other = $this->customer->contacts()->create(['name' => 'Bia', 'email' => 'bia@example.test'])->refresh();
        $pending = $this->customer->contacts()->create(['name' => 'Carlos', 'email' => 'carlos@example.test'])->refresh();
        foreach ([$active, $other] as $full) {
            app(ManageCustomerPortal::class)->scope($actor, $this->customer, $full->refresh(), true, $full->portal_version);
        }
        $state = app(CertificateAccess::class)->archiveContacts($actor, $this->customer->id);
        $ids = [$active->id, $pending->id];
        $selection = CertificateAccess::archiveSelection($state, $ids);
        $this->assertSame([$pending->id], $selection['unavailable']->keys()->all());
        $this->assertSame([$active->id], array_keys($selection['phones']));
        $revision = app(ImportExistingCertificate::class)->execute($actor, $this->data() + [
            'authorized' => $ids, 'snapshot' => $state['snapshot'], 'notify' => true, 'notify_whatsapp' => true, 'chait_confirm' => true,
        ]);
        $deliveries = DB::table('portal_certificate_deliveries')->where('certificate_id', $revision->certificate_id);
        $this->assertSame($ids, (clone $deliveries)->where('channel', 'email')->orderBy('customer_contact_id')->pluck('customer_contact_id')->all());
        $this->assertSame($active->id, $deliveries->where('channel', 'chait')->sole()->customer_contact_id);
        $this->assertSame($pending->id, DB::table('portal_certificate_grants')->where('certificate_id', $revision->certificate_id)->sole()->customer_contact_id);
    }

    public function test_whatsapp_refuses_changed_numbers_missing_eligibility_and_unrelated_or_repeated_choices(): void
    {
        [$active, $first] = $this->whatsAppContact();
        $actor = $this->member->user;
        $payload = ['authorized' => [$active->id], 'snapshot' => $this->snapshot(), 'notify_whatsapp' => true, 'chait_confirm' => true];
        $active->update(['phones' => []]);
        $withoutPhone = $this->snapshot();
        $action = app(ImportExistingCertificate::class);
        $reject = function (array $input, string $field) use ($action, $actor) {
            try {
                $action->execute($actor, $input + $this->data());
                $this->fail('Invalid WhatsApp choice accepted');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey($field, $error->errors());
            }
        };
        $reject(['snapshot' => $withoutPhone] + $payload, 'notify_whatsapp');
        $active->update(['phones' => [['country' => 'BR', 'number' => '5511987654321'], ['country' => 'BR', 'number' => '5511998765432']]]);
        $reject($payload, 'authorized');
        $payload['snapshot'] = $this->snapshot();
        $reject(['chait_choices' => [$active->id => [$first, $first]]] + $payload, 'authorized');
        $reject(['chait_choices' => [$active->id + 100 => [$first]]] + $payload, 'authorized');
        foreach ([[], ['5511987654321'], [str_repeat('a', 64)]] as $invalid) {
            $reject(['chait_choices' => [$active->id => $invalid]] + $payload, 'chait_choices.'.$active->id);
        }
        $this->assertFalse(DocumentNumber::query()->exists());
        $this->assertEmpty(Storage::disk('private')->allFiles());
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_multiple_phones_default_to_first_and_deliver_each_chosen_number_once(bool $both): void
    {
        [$active] = $this->whatsAppContact();
        $active->update(['phones' => [['country' => 'BR', 'number' => '5511998765432'], ['country' => 'BR', 'number' => '5511987654321']]]);
        $actor = $this->member->user;
        $state = app(CertificateAccess::class)->archiveContacts($actor, $this->customer->id);
        $selection = CertificateAccess::archiveSelection($state, [$active->id]);
        $keys = array_keys($selection['ambiguous'][$active->id]);
        $this->assertCount(2, $keys);
        $input = ['authorized' => [$active->id], 'snapshot' => $state['snapshot'], 'notify_whatsapp' => true, 'chait_confirm' => true];
        if ($both) {
            $input['chait_choices'] = [$active->id => $keys];
        }
        $revision = app(ImportExistingCertificate::class)->execute($actor, $this->data() + $input);
        $rows = DB::table('portal_certificate_deliveries')->where('certificate_id', $revision->certificate_id)->orderBy('id')->get();
        $expected = $both ? ['5511998765432', '5511987654321'] : ['5511998765432'];
        $this->assertSame($both ? $keys : [$keys[0]], $rows->pluck('phone_key')->all());
        $this->assertCount(1, $rows->pluck('operation_uuid')->unique());
        $this->assertCount(count($expected), $rows->pluck('event_uuid')->unique());
        $this->mock(ProbeProcess::class)->shouldReceive('run')->times(count($expected))->andReturn('["8.8.8.8"]');
        $addresses = [];
        $this->mock(CommercialChait::class)->shouldReceive('send')->times(count($expected))->andReturnUsing(function ($webhook, $ip, $uuid, $data) use (&$addresses) {
            $addresses[] = $data['address'];

            return [DeliveryStatus::Processed, null];
        });
        foreach ($rows as $row) {
            $job = new DeliverCertificate($this->member->tenant_id, $actor->id, $row->id);
            app()->call([$job, 'handle']);
            app()->call([$job, 'handle']);
        }
        $this->assertSame($expected, $addresses);
    }

    public function test_initial_whatsapp_requires_availability_consent_and_verified_integration(): void
    {
        [$contact, $key, $integration] = $this->whatsAppContact();
        $payload = ['authorized' => [$contact->id], 'snapshot' => $this->snapshot(), 'notify_whatsapp' => true, 'chait_confirm' => true];
        $action = app(ImportExistingCertificate::class);
        foreach ([
            [['available' => false], 'notify_whatsapp'],
            [['authorized' => []], 'authorized'],
            [['snapshot' => null], 'authorized'],
            [['chait_confirm' => false], 'chait_confirm'],
            [['chait_to' => [$key]], 'authorized'],
            [['recipients' => [$contact->id]], 'authorized'],
            [['chait_choices' => [$contact->id => ['5511998765432']]], 'authorized'],
            [[], 'notify_whatsapp'],
        ] as [$overrides, $field]) {
            if (! $overrides) {
                $integration->forceFill(['enabled' => false, 'verified_at' => null, 'last_test_result' => null, 'last_test_at' => null])->save();
            }
            try {
                $action->execute($this->member->user, $overrides + $payload + $this->data());
                $this->fail('Unauthorized WhatsApp destination');
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey($field, $failure->errors());
            }
        }
        $this->assertFalse(DocumentNumber::query()->exists());
        $this->assertDatabaseMissing('portal_certificate_deliveries', ['tenant_id' => $this->member->tenant_id]);
        $this->assertEmpty(Storage::disk('private')->allFiles());
    }

    #[TestWith(['phone'])]
    #[TestWith(['integration'])]
    #[TestWith(['access'])]
    #[TestWith(['disabled_link'])]
    #[TestWith(['disabled_account'])]
    #[TestWith(['revocation'])]
    public function test_initial_whatsapp_only_revalidates_before_delivery(string $changed): void
    {
        [$contact, , $integration] = $this->whatsAppContact();
        $member = $this->member;
        $revision = app(ImportExistingCertificate::class)->execute($member->user, $this->data() + [
            'authorized' => [$contact->id], 'snapshot' => $this->snapshot(), 'notify_whatsapp' => true, 'chait_confirm' => true,
        ]);
        $row = DB::table('portal_certificate_deliveries')->where('certificate_id', $revision->certificate_id)->sole();
        $this->assertSame('chait', $row->channel);
        $this->assertTrue((bool) $row->initial_import);
        $this->mock(CommercialChait::class)->shouldNotReceive('send');
        if ($changed === 'phone') {
            $contact->update(['phones' => []]);
        } elseif ($changed === 'integration') {
            $integration->increment('version');
        } elseif ($changed === 'disabled_link') {
            $link = $this->customer->portalUsers()->sole();
            app(ManageCustomerPortal::class)->disable($member->user, $this->customer, $link->id, $link->access_version);
        } elseif ($changed === 'disabled_account') {
            User::where('email', $contact->email)->sole()->forceFill(['disabled_at' => now()])->saveOrFail();
        } elseif ($changed === 'revocation') {
            app(ManageCustomerPortal::class)->invalidate($member->user, $this->customer, $contact);
        } else {
            $access = app(CertificateAccess::class);
            $snapshot = $access->state($member->user, $revision->certificate)['snapshot'];
            $access->change($member->user, [$revision->certificate_id => $snapshot], 'remove', [$contact->id]);
        }
        if (in_array($changed, ['disabled_link', 'disabled_account', 'revocation'], true)) {
            $this->assertSame([], CertificateWhatsApp::options(collect([$contact->id => $contact])));
        }
        app()->call([new DeliverCertificate($member->tenant_id, $member->user_id, $row->id), 'handle']);
        $this->assertDatabaseHas('portal_certificate_deliveries', ['id' => $row->id, 'status' => 'suppressed']);
    }

    public function test_whatsapp_only_notifies_active_authorized_contacts_and_rechecks_the_phone(): void
    {
        [$contact, $key] = $this->whatsAppContact();
        $actor = $this->member->user;
        $tenant = $this->member->tenant;
        $revision = app(ImportExistingCertificate::class)->execute($actor, $this->data() + ['authorized' => [$contact->id]]);
        $certificate = $revision->certificate;
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($tenant);
        $this->mock(ProbeProcess::class)->shouldReceive('run')->once()->andReturn('["8.8.8.8"]');
        $this->mock(CommercialChait::class)->shouldReceive('send')->once()->withArgs(function ($url, $ip, $event, $data) use ($tenant) {
            $this->assertSame('5511998765432', $data['address']);
            $this->assertStringContainsString(route('portal.login', ['tenant' => $tenant->slug], false), $data['body']);
            $this->assertStringNotContainsString('ARQ-0045', $data['body']);
            $this->assertStringNotContainsString('#', $data['body']);

            return Str::isUuid($event);
        })->andReturn([DeliveryStatus::Processed, null]);
        $rows = DB::table('portal_certificate_deliveries')->where('certificate_id', $certificate->id);
        $payload = ['email' => false, 'chait' => true, 'chait_to' => [$key], 'chait_confirm' => true];
        Livewire::test(ListCertificates::class)->callTableAction('portal_send', $certificate, $payload)->assertHasNoTableActionErrors();
        $row = $rows->sole();
        $this->assertSame('chait', $row->channel);
        $job = new DeliverCertificate($tenant->id, $actor->id, $row->id);
        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);
        $this->assertSame('chait_processed', $rows->sole()->status);

        $access = app(CertificateAccess::class);
        $snapshot = [$certificate->id => $access->state($actor, $certificate)['snapshot']];
        $uuid = (string) Str::uuid();
        foreach ([false, true] as $confirm) {
            try {
                $access->change($actor, $snapshot, 'send', [$contact->id], $uuid, [$confirm ? 'invalid' : $key], $confirm);
                $this->fail('Invalid destination');
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey($confirm ? 'chait_to' : 'chait_confirm', $failure->errors());
                $this->assertSame(1, $rows->count());
            }
        }
        $access->change($actor, $snapshot, 'send', [$contact->id], $uuid, [$key], true);
        $access->change($actor, $snapshot, 'send', [$contact->id], $uuid, [$key], true);
        $this->assertSame(3, $rows->count());
        $pending = (clone $rows)->where('status', 'pending')->where('channel', 'chait')->sole();
        $access->change($actor, $snapshot, 'send', [], (string) Str::uuid(), [$key], true);
        $revoked = (clone $rows)->where('status', 'pending')->where('channel', 'chait')->latest('id')->first();
        $phones = $contact->phones;
        $contact->update(['phones' => []]);
        app()->call([new DeliverCertificate($tenant->id, $actor->id, $pending->id), 'handle']);
        $this->assertSame('suppressed', (clone $rows)->find($pending->id)->status);
        $contact->update(['phones' => $phones]);
        $access->change($actor, $snapshot, 'remove', [$contact->id]);
        Livewire::test(ListCertificates::class)->mountTableAction('portal_send', $certificate)
            ->assertMountedActionModalSee('WhatsApp · Chait')
            ->assertMountedActionModalSee('Abrir cadastro do cliente')
            ->assertMountedActionModalSee('Autorize um contato para enviar o aviso pelo WhatsApp.');
        app()->call([new DeliverCertificate($tenant->id, $actor->id, $revoked->id), 'handle']);
        $this->assertSame('suppressed', $rows->find($revoked->id)->status);
    }

    private function hidden(callable $read): void
    {
        try {
            $read();
            $this->fail('Documento indevidamente disponível.');
        } catch (HttpExceptionInterface $error) {
            $this->assertSame(404, $error->getStatusCode());
        }
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_restricted_full_hold_and_replacement_invalidate_direct_and_zip_access(bool $remote): void
    {
        $r2 = $remote ? new FakeR2 : null;
        $tenant = $this->member->tenant;
        $actor = $this->member->user;
        $manager = app(ManageCustomerPortal::class);
        $access = app(CertificateAccess::class);
        $portal = app(PortalCertificates::class);
        $batches = app(PortalDownloadBatches::class);
        foreach (['Ana', 'Bia', 'Carlos'] as $name) {
            $email = Str::lower(Str::random(16)).'@example.test';
            $contact = $this->customer->contacts()->create(compact('name', 'email'))->refresh();
            if ($name === 'Carlos') {
                $manager->scope($actor, $this->customer, $contact, true, $contact->portal_version);
            }
            $token = parse_url($manager->issue($actor, $this->customer, $contact->refresh()), PHP_URL_FRAGMENT);
            app(ClaimCustomerPortalInvite::class)->execute($tenant, $token, $email, 'SenhaFicticia#2026');
            $user = User::where('email', $email)->sole();
            $links[$name] = [$user, $tenant, app(PortalAccess::class)->links($user, $tenant)->sole()];
            $contacts[$name] = $contact->id;
            $this->activate($this->member);
        }
        $import = app(ImportExistingCertificate::class);
        $first = $import->execute($actor, $this->data() + ['authorized' => [$contacts['Ana']]]);
        $certificate = $first->certificate;
        $this->assertSame('76eafab3e76a17da3af51ad0a4b774bf3c9e8f7166756fcac602a3f87aff9f7b', $first->pdf_sha256);
        $this->assertDatabaseMissing('portal_certificate_deliveries', ['certificate_id' => $certificate->id]);
        $this->assertSame('002', $portal->list(...$links['Ana'])->first()->original_revision);
        $this->assertSame($this->bytes, $portal->download(...[...$links['Carlos'], $first->id])[2]);
        $this->hidden(fn () => $portal->download(...[...$links['Bia'], $first->id]));
        app(SendCertificate::class)->execute($actor, $first, [$contacts['Ana']], (string) Str::uuid());
        $this->assertDatabaseHas('portal_certificate_deliveries', ['certificate_id' => $certificate->id, 'initial_import' => false]);
        $change = fn ($action, $ids = []) => $access->change($actor, [$certificate->id => $access->state($actor, $certificate)['snapshot']], $action, $ids);
        $change('hold');
        foreach ($links as $link) {
            $this->assertSame(0, $portal->list(...$link)->total());
            $this->hidden(fn () => $batches->prepare(...[...$link, [$first->id]]));
        }
        $change('release');
        $change('remove', [$contacts['Ana']]);
        $zip = $batches->prepare(...[...$links['Carlos'], [$first->id]]);
        $this->assertStringStartsWith('PK', $batches->download(...[...$links['Carlos'], $zip]));
        $next = $import->execute($actor, ['expected_revision_id' => $first->id, 'revision' => '03', 'authorized' => [$contacts['Ana']]] + $this->data());
        $this->hidden(fn () => $batches->download(...[...$links['Carlos'], $zip]));
        $this->hidden(fn () => $portal->download(...[...$links['Carlos'], $first->id]));
        $this->hidden(fn () => $portal->download(...[...$links['Ana'], $next->id]));
        $this->assertSame($this->bytes, $portal->download(...[...$links['Carlos'], $next->id])[2]);
        if ($r2) {
            $path = "/send-test-{$tenant->id}/tenants/{$tenant->id}/{$zip}";
            $this->assertArrayHasKey($path, $r2->objects);
            DB::table('portal_download_batches')->where('identifier', $zip)->update(['expires_at' => now()->subMinute()]);
            config(['filesystems.private_disk' => 'private']);
            $this->artisan('portal:expire-downloads')->assertSuccessful();
            $this->assertArrayNotHasKey($path, $r2->objects);
            $this->assertSame($this->bytes, $portal->download(...[...$links['Carlos'], $next->id])[2]);
        }
    }

    public function test_import_only_can_explicitly_invite_once_but_cannot_resend(): void
    {
        $contact = $this->customer->contacts()->create(['name' => 'Ana', 'email' => Str::lower(Str::random(16)).'@example.test']);
        $member = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($member, PermissionKey::CertificatesImportExisting);
        $this->activate($member);
        $this->captureCompanyMail();
        $revision = app(ImportExistingCertificate::class)->execute($member->user, $this->data() + ['authorized' => [$contact->id], 'notify' => true, 'snapshot' => $this->snapshot($member)]);
        $delivery = DB::table('portal_certificate_deliveries')->where('certificate_id', $revision->certificate_id)->sole();
        $job = new DeliverCertificate($member->tenant_id, $member->user_id, $delivery->id);
        app()->call([$job, 'handle']);
        $this->assertDatabaseHas('portal_certificate_deliveries', ['id' => $delivery->id, 'status' => 'accepted']);
        $this->assertDenied(fn () => app(SendCertificate::class)->execute($member->user, $revision, [$contact->id], (string) Str::uuid()));
    }

    public function test_mysql_rejects_a_duplicate_email_or_phone_within_the_same_import(): void
    {
        [$contact] = $this->whatsAppContact();
        $revision = app(ImportExistingCertificate::class)->execute($this->member->user, $this->data() + [
            'authorized' => [$contact->id], 'notify' => true, 'snapshot' => $this->snapshot(),
            'notify_whatsapp' => true, 'chait_confirm' => true,
        ]);
        $rows = DB::table('portal_certificate_deliveries')->where('certificate_id', $revision->certificate_id)->get();
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $duplicate = (array) $row;
            unset($duplicate['id']);
            if ($row->channel === 'chait') {
                $duplicate['event_uuid'] = (string) Str::uuid();
                $this->assertDatabaseHas('activity_logs', [
                    'tenant_id' => $this->member->tenant_id, 'action' => 'certificate.delivery_requested',
                    'context->delivery_id' => $row->id, 'context->whatsapp_consent_confirmed' => true,
                ]);
            }
            try {
                DB::table('portal_certificate_deliveries')->insert($duplicate);
                $this->fail('Duplicate delivery accepted.');
            } catch (UniqueConstraintViolationException $error) {
                $this->assertStringContainsString('portal_delivery_once', $error->getMessage());
            }
        }
    }
}
