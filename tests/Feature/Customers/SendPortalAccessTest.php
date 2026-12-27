<?php

namespace Tests\Feature\Customers;

use App\Actions\Customers\ManageCustomers;
use App\Actions\Portal\ClaimCustomerPortalInvite;
use App\Actions\Portal\ManageCustomerPortal;
use App\Actions\Portal\SendPortalAccess;
use App\Enums\DeliveryStatus;
use App\Enums\PermissionKey;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\TenantIntegration;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Integrations\CommercialChait;
use App\Services\Integrations\ProbeProcess;
use App\Services\Integrations\SmtpDelivery;
use App\Services\Integrations\UnconfirmedSmtpDelivery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Authorization\AuthorizationTestCase;

class SendPortalAccessTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private Customer $customer;

    private CustomerContact $contact;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://localhost', 'services.chait.allowed_hosts' => ['hooks.example.com']]);
        $this->member = TenantMembership::factory()->create();
        $this->activate($this->member);
        $this->roleFor($this->member, PermissionKey::CustomersManage);
        $this->customer = app(ManageCustomers::class)->save($this->member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente fictício']);
        $this->contact = $this->customer->contacts()->create([
            'name' => 'Ana', 'email' => Str::lower(Str::random(16)).'@example.test',
            'phones' => [['country' => 'BR', 'number' => '5511998765432']],
        ])->refresh();
    }

    private function configureWhatsApp(): void
    {
        $now = now();
        (new TenantIntegration)->forceFill(['channel' => 'chait', 'enabled' => true, 'last_test_at' => $now,
            'verified_at' => $now, 'last_test_result' => 'success',
            'configuration' => ['webhook_url' => 'https://hooks.example.com/webhooks/'.str_repeat('a', 64)]])->save();
    }

    private function expectWhatsApp(bool $active, DeliveryStatus $status = DeliveryStatus::Processed): void
    {
        $this->configureWhatsApp();
        $this->mock(ProbeProcess::class)->shouldReceive('run')->once()->andReturn('["8.8.8.8"]');
        $this->mock(CommercialChait::class)->shouldReceive('send')->once()->withArgs(function ($webhook, $ip, $event, $message) use ($active) {
            $this->assertTrue(Str::isUuid($event));
            $this->assertEqualsCanonicalizing(['address', 'name', 'body'], array_keys($message));
            $this->assertSame('5511998765432', $message['address']);
            $this->assertStringContainsString('https://localhost'.route('portal.login', ['tenant' => $this->member->tenant->slug], false), $message['body']);
            $this->assertSame(! $active, str_contains($message['body'], 'convite por e-mail'));
            foreach (['#', 'activate', 'token', '.pdf', $this->contact->email] as $private) {
                $this->assertStringNotContainsString($private, $message['body']);
            }

            return true;
        })->andReturn([$status, null]);
    }

    private function key(): string
    {
        return array_key_first(app(SendPortalAccess::class)->phoneOptions($this->member->user, $this->customer, $this->contact));
    }

    private function send(bool $email, ?string $phone = null, bool $consent = true): array
    {
        return app(SendPortalAccess::class)->execute($this->member->user, $this->customer, $this->contact,
            $this->contact->portal_version, $email, $phone, $consent);
    }

    public function test_whatsapp_alone_before_activation_never_issues_an_invite_or_creates_a_user(): void
    {
        $this->expectWhatsApp(false);
        $result = $this->send(false, $this->key());
        $this->assertSame(['whatsapp'], array_keys($result));
        $this->assertTrue($result['whatsapp']['success']);
        $this->assertFalse($this->customer->portalInvites()->exists());
        $this->assertFalse($this->customer->portalUsers()->exists());
        $this->assertFalse(User::where('email', $this->contact->email)->exists());
        $events = DB::table('activity_logs')->where('tenant_id', $this->member->tenant_id)->where('subject_id', $this->contact->id)
            ->whereIn('action', ['customer_portal.access_requested', 'customer_portal.access_result'])->pluck('context', 'action');
        $this->assertCount(2, $events);
        $this->assertTrue(json_decode($events['customer_portal.access_requested'], true)['whatsapp_consent_confirmed']);
        foreach ([$this->contact->email, '5511998765432', 'https://', $this->key()] as $private) {
            $this->assertStringNotContainsString($private, $events->toJson());
        }
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_both_channels_respect_activation_and_never_change_access_scope(bool $active): void
    {
        $actor = $this->member->user;
        $manager = app(ManageCustomerPortal::class);
        $first = $manager->issue($actor, $this->customer, $this->contact);
        if ($active) {
            app(ClaimCustomerPortalInvite::class)->execute($this->member->tenant, parse_url($first, PHP_URL_FRAGMENT), $this->contact->email, 'SenhaFicticia#2026');
        }
        $mail = $this->captureCompanyMail();
        $this->expectWhatsApp($active);
        $result = $this->send(true, $this->key());
        $this->assertTrue($result['email']['success']);
        $this->assertTrue($result['whatsapp']['success']);
        $message = $mail->messages()->sole()->getOriginalMessage();
        $this->assertSame($this->contact->email, $message->getTo()[0]->getAddress());
        $this->assertEmpty($message->getAttachments());
        $this->assertFalse((bool) $this->contact->fresh()->portal_full_access);
        $this->assertSame($this->contact->portal_version, $this->contact->fresh()->portal_version);
        if ($active) {
            $login = 'https://localhost'.route('portal.login', ['tenant' => $this->member->tenant->slug], false);
            $this->assertStringContainsString('href="'.$login.'"', $message->getHtmlBody());
            $this->assertStringContainsString($login, $message->getTextBody());
            $this->assertDoesNotMatchRegularExpression('/#[a-f0-9]{64}/', $message->getHtmlBody().$message->getTextBody());
            $this->assertNotNull($this->customer->portalInvites()->sole()->claimed_at);
        } else {
            $this->assertNotNull($this->customer->portalInvites()->oldest('id')->first()->revoked_at);
            $this->assertSame(1, $this->customer->portalInvites()->whereNull('revoked_at')->count());
            $this->assertStringContainsString('Ativar meu acesso', $message->getHtmlBody());
            $this->assertStringContainsString('O convite vale por 30 minutos', $message->getTextBody());
            $this->assertStringNotContainsString($first, $message->getHtmlBody().$message->getTextBody());
        }
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_partial_failures_report_the_status_of_each_channel(bool $failEmail): void
    {
        $mail = $this->captureCompanyMail($failEmail ? $this->contact->email : null);
        $this->expectWhatsApp(false, $failEmail ? DeliveryStatus::Processed : DeliveryStatus::Unknown);
        $result = $this->send(true, $this->key());
        $this->assertSame(! $failEmail, $result['email']['success']);
        $this->assertSame($failEmail, $result['whatsapp']['success']);
        $this->assertSame(! $failEmail, $mail->messages()->isNotEmpty());
        $this->assertSame(! $failEmail, $this->customer->portalInvites()->whereNull('revoked_at')->exists());
    }

    public function test_an_unconfirmed_smtp_response_keeps_a_potentially_delivered_link_valid(): void
    {
        $this->captureCompanyMail();
        $this->mock(SmtpDelivery::class)->shouldReceive('send')->once()->andThrow(new UnconfirmedSmtpDelivery);
        $result = $this->send(true);
        $this->assertFalse($result['email']['success']);
        $this->assertStringContainsString('sem confirmação', $result['email']['message']);
        $this->assertNull($this->customer->portalInvites()->sole()->revoked_at);
        $this->assertDatabaseMissing('activity_logs', ['tenant_id' => $this->member->tenant_id, 'action' => 'customer_portal_invite.sent']);
        $this->assertDatabaseHas('activity_logs', ['tenant_id' => $this->member->tenant_id,
            'action' => 'customer_portal.access_result', 'context->status' => DeliveryStatus::Unknown->value]);
    }

    public function test_unlinked_platform_admin_can_only_receive_the_public_login_url_over_whatsapp(): void
    {
        User::factory()->platformAdmin()->create(['email' => $this->contact->email]);
        $mail = $this->captureCompanyMail();
        $this->expectWhatsApp(false);
        $result = $this->send(true, $this->key());
        $this->assertFalse($result['email']['success']);
        $this->assertTrue($result['whatsapp']['success']);
        $this->assertEmpty($mail->messages());
        $this->assertFalse($this->customer->portalInvites()->exists());
        $this->assertFalse($this->customer->portalUsers()->exists());
    }

    public function test_a_phone_changed_during_smtp_requires_new_consent_before_sending_whatsapp(): void
    {
        $this->captureCompanyMail();
        $this->configureWhatsApp();
        $this->mock(ProbeProcess::class)->shouldNotReceive('run');
        $this->mock(CommercialChait::class)->shouldNotReceive('send');
        $this->mock(SmtpDelivery::class)->shouldReceive('send')->once()->andReturnUsing(function () {
            $this->contact->update(['phones' => [['country' => 'BR', 'number' => '5511998765433']]]);
        });
        $key = $this->key();
        $result = $this->send(true, $key);
        $this->assertNotSame($key, $this->key());
        $this->assertTrue($result['email']['success']);
        $this->assertFalse($result['whatsapp']['success']);
    }

    public function test_no_delivery_uses_unverified_settings_or_unconfirmed_invalid_or_stale_destinations(): void
    {
        $this->mock(CommercialChait::class)->shouldNotReceive('send');
        $key = $this->key();
        $results = $this->send(true, $key);
        $this->assertFalse($results['email']['success']);
        $this->assertFalse($results['whatsapp']['success']);
        $this->assertFalse($this->customer->portalInvites()->exists());
        foreach ([
            'email' => fn () => $this->send(false),
            'chait_confirm' => fn () => $this->send(true, $key, false),
            'phone_key' => fn () => $this->send(true, '5511998765432'),
            'recipient_email' => function () use ($key) {
                app(ManageCustomerPortal::class)->blockContact($this->member->user, $this->customer, $this->contact, $this->contact->portal_version);
                $this->send(true, $key);
            },
        ] as $field => $attempt) {
            try {
                $attempt();
                $this->fail('Invalid destination accepted.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey($field, $error->errors());
            }
        }
        $this->assertFalse($this->customer->portalInvites()->exists());
    }

    public function test_requires_management_permission_and_membership_in_the_contacts_tenant(): void
    {
        $action = app(SendPortalAccess::class);
        $key = $this->key();
        foreach ([TenantMembership::factory()->for($this->member->tenant)->create(), TenantMembership::factory()->create()] as $member) {
            $this->activate($member);
            $this->roleFor($member, $member->tenant_id === $this->member->tenant_id ? PermissionKey::CertificatesPublish : PermissionKey::CustomersManage);
            $this->assertDenied(fn () => $action->phoneOptions($member->user, $this->customer, $this->contact));
            $this->assertDenied(fn () => $action->execute($member->user, $this->customer, $this->contact, $this->contact->portal_version, true, $key, true));
        }
    }
}
