<?php

namespace Tests\Feature\Platform;

use App\Actions\Platform\ChangeTenantStatus;
use App\Actions\Platform\ClaimAdministratorInvite;
use App\Actions\Platform\IssueAdministratorInvite;
use App\Actions\Platform\RevokeAdministratorInvites;
use App\Enums\AdministratorInvitePurpose as Purpose;
use App\Enums\PermissionKey;
use App\Enums\TenantStatus;
use App\Mail\AdministratorInvitationMail;
use App\Models\ActivityLog;
use App\Models\AdministratorInvite;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdministratorInvitationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_provision_requires_recipient_acceptance_and_creates_only_the_tenant_administrator(): void
    {
        $operator = User::factory()->platformAdmin()->create();
        $tenant = Tenant::factory()->create();

        $invite = $this->issue($operator, $tenant, Purpose::Provision);
        $token = $this->tokenForLastMail();

        $this->assertSame(hash('sha256', $token), $invite->token_hash);
        $this->assertStringNotContainsString($token, $invite->toJson());
        $this->assertStringContainsString('/administrator-access#', Mail::sent(AdministratorInvitationMail::class)->last()->acceptUrl);
        $this->assertDatabaseMissing('users', ['email' => 'first-admin@example.test']);
        $this->assertSame(0, $tenant->memberships()->count());
        $this->assertFalse($operator->canAccessTenant($tenant));

        $this->post('/administrator-access', [
            'token' => $token, 'email' => 'first-admin@example.test',
            'password' => 'exclusive-password-123', 'password_confirmation' => 'exclusive-password-123',
        ])->assertOk()->assertSee('Convite aceito');

        $recipient = User::query()->where('email', 'first-admin@example.test')->firstOrFail();
        $this->assertNotNull($recipient->email_verified_at);
        $this->assertTrue(Hash::check('exclusive-password-123', $recipient->password));
        $this->assertFalse($recipient->is_platform_admin);
        $this->assertTrue($recipient->canAccessTenant($tenant));
        $this->assertFalse($operator->canAccessTenant($tenant));
        $membership = $recipient->memberships()->sole();
        $this->assertNotNull($invite->fresh()->claimed_at);
        $this->assertSame($membership->id, $invite->fresh()->claimed_membership_id);
        $this->assertDatabaseHas('activity_logs', ['action' => 'administrator_invite.issued', 'actor_user_id' => $operator->id, 'tenant_id' => $tenant->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'administrator_invite.claimed', 'actor_user_id' => $recipient->id, 'actor_membership_id' => $membership->id]);

        $context = app(TenantContext::class);
        $context->activate($recipient, $tenant);
        $this->assertTrue(Gate::forUser($recipient)->allows(PermissionKey::CompanyManage->value));
        $this->assertFalse(Gate::forUser($recipient)->allows(PermissionKey::CertificatesApprove->value));
        $context->clear();

        $this->assertDenied(fn () => app(ClaimAdministratorInvite::class)->execute($token, $recipient->email, 'exclusive-password-123'));
        $this->assertSame(1, $tenant->memberships()->count());
        $this->assertStringNotContainsString($token, ActivityLog::query()->get()->toJson());
    }

    public function test_recovery_of_existing_identity_preserves_other_tenants_and_global_password(): void
    {
        $operator = User::factory()->platformAdmin()->create();
        $tenant = Tenant::factory()->create();
        $former = TenantMembership::factory()->for($tenant)->create();
        $existing = TenantMembership::factory()->create();
        $user = $existing->user;
        $originalHash = $user->password;

        $invite = $this->issue($operator, $tenant, Purpose::Recovery, $user->email);
        $token = $this->tokenForLastMail();

        $this->assertDenied(fn () => app(ClaimAdministratorInvite::class)->execute($token, $user->email, 'incorrect'));
        $this->assertFalse($user->canAccessTenant($tenant));
        app(ClaimAdministratorInvite::class)->execute($token, $user->email, 'password');

        $this->assertSame($originalHash, $user->fresh()->password);
        $this->assertTrue($user->canAccessTenant($tenant));
        $this->assertTrue($user->canAccessTenant($existing->tenant));
        $this->assertSame(2, $tenant->memberships()->count());
        $this->assertDatabaseHas('tenant_user', ['id' => $former->id, 'status' => 'active']);
        $this->assertSame($user->id, $invite->fresh()->recipient_user_id);
        $this->assertFalse($operator->canAccessTenant($tenant));
        $this->assertDatabaseHas('activity_logs', ['action' => 'administrator_invite.claimed', 'actor_user_id' => $user->id]);
    }

    public function test_operator_can_cancel_pending_invite_with_audited_reason(): void
    {
        $operator = User::factory()->platformAdmin()->create();
        $tenant = Tenant::factory()->create();
        $invite = $this->issue($operator, $tenant, Purpose::Provision);
        $token = $this->tokenForLastMail();

        app(RevokeAdministratorInvites::class)->execute($operator, $tenant, 'Destinatário corrigido');

        $this->assertNotNull($invite->fresh()->revoked_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'administrator_invite.revoked', 'tenant_id' => $tenant->id, 'actor_user_id' => $operator->id]);
        $this->assertDenied(fn () => app(ClaimAdministratorInvite::class)->execute($token, $invite->recipient_email, 'exclusive-password-123'));
    }

    public function test_pending_invites_are_replaced_and_revoked_when_tenant_is_deactivated(): void
    {
        $operator = User::factory()->platformAdmin()->create();
        $tenant = Tenant::factory()->create();
        $first = $this->issue($operator, $tenant, Purpose::Provision);
        $firstToken = $this->tokenForLastMail();
        $second = $this->issue($operator, $tenant, Purpose::Provision);
        $secondToken = $this->tokenForLastMail();

        $this->assertNotNull($first->fresh()->revoked_at);
        $this->assertDenied(fn () => app(ClaimAdministratorInvite::class)->execute($firstToken, $first->recipient_email, 'exclusive-password-123'));

        $change = app(ChangeTenantStatus::class);
        $change->execute($operator, $tenant, TenantStatus::Inactive, 'Suspensão');
        $this->assertNotNull($second->fresh()->revoked_at);
        $change->execute($operator, $tenant, TenantStatus::Active, 'Reativação');
        $this->assertDenied(fn () => app(ClaimAdministratorInvite::class)->execute($secondToken, $second->recipient_email, 'exclusive-password-123'));
        $this->assertSame(0, $tenant->memberships()->count());
    }

    public function test_expired_invite_wrong_email_and_deactivated_issuer_are_denied(): void
    {
        $operator = User::factory()->platformAdmin()->create();
        $tenant = Tenant::factory()->create();
        $invite = $this->issue($operator, $tenant, Purpose::Provision);
        $token = $this->tokenForLastMail();

        $this->assertDenied(fn () => app(ClaimAdministratorInvite::class)->execute($token, 'other@example.test', 'exclusive-password-123'));
        $this->travel(31)->minutes();
        $this->assertDenied(fn () => app(ClaimAdministratorInvite::class)->execute($token, $invite->recipient_email, 'exclusive-password-123'));
        $this->travelBack();

        $operator->disabled_at = now();
        $operator->save();
        $this->assertDenied(fn () => app(ClaimAdministratorInvite::class)->execute($token, $invite->recipient_email, 'exclusive-password-123'));
        $this->assertNull($invite->fresh()->claimed_at);
    }

    public function test_invitation_issuance_checks_platform_authority_password_and_purpose(): void
    {
        $operator = User::factory()->platformAdmin()->create();
        $ordinary = User::factory()->create();
        $new = Tenant::factory()->create();
        $established = TenantMembership::factory()->create()->tenant;

        $this->assertDenied(fn () => $this->issue($ordinary, $new, Purpose::Provision));
        $this->assertDenied(fn () => app(IssueAdministratorInvite::class)->execute($operator, $new, Purpose::Provision, 'Pessoa fictícia', 'a@example.test', 'Motivo', 'wrong'));
        $this->assertDenied(fn () => $this->issue($operator, $new, Purpose::Recovery));
        $this->assertDenied(fn () => $this->issue($operator, $established, Purpose::Provision));
        $this->assertDenied(fn () => $this->issue($operator, $new, Purpose::Provision, $operator->email));
        $this->assertSame(0, AdministratorInvite::query()->count());
        Mail::assertNothingSent();
    }

    public function test_existing_disabled_identity_and_platform_identity_cannot_claim_an_invitation(): void
    {
        $operator = User::factory()->platformAdmin()->create();
        $tenant = Tenant::factory()->create();
        $recipient = User::factory()->create();
        $invite = $this->issue($operator, $tenant, Purpose::Provision, $recipient->email);
        $token = $this->tokenForLastMail();
        $recipient->disabled_at = now();
        $recipient->save();
        $this->assertDenied(fn () => app(ClaimAdministratorInvite::class)->execute($token, $recipient->email, 'password'));
        $recipient->disabled_at = null;
        $recipient->is_platform_admin = true;
        $recipient->save();
        $this->assertDenied(fn () => app(ClaimAdministratorInvite::class)->execute($token, $recipient->email, 'password'));
        $this->assertNull($invite->fresh()->claimed_at);
        $this->assertSame(0, $tenant->memberships()->count());
    }

    public function test_claimed_membership_foreign_key_prevents_cross_tenant_binding_in_mysql(): void
    {
        $operator = User::factory()->platformAdmin()->create();
        $tenant = Tenant::factory()->create();
        $foreign = TenantMembership::factory()->create();
        $invite = $this->issue($operator, $tenant, Purpose::Provision);

        try {
            DB::table('administrator_invites')->where('id', $invite->id)->update([
                'claimed_at' => now(), 'claimed_membership_id' => $foreign->id,
            ]);
            $this->fail('A cross-tenant claim should be rejected by MySQL.');
        } catch (QueryException $exception) {
            $this->assertSame(1452, $exception->errorInfo[1]);
        }

        $this->assertNull($invite->fresh()->claimed_at);
    }

    public function test_recovery_restores_a_disabled_membership_without_resetting_global_identity(): void
    {
        $operator = User::factory()->platformAdmin()->create();
        $membership = TenantMembership::factory()->inactive()->create();
        $user = $membership->user;
        $before = $user->password;

        $invite = $this->issue($operator, $membership->tenant, Purpose::Recovery, $user->email);
        app(ClaimAdministratorInvite::class)->execute($this->tokenForLastMail(), $user->email, 'password');

        $this->assertSame($membership->id, $invite->fresh()->claimed_membership_id);
        $this->assertTrue($user->canAccessTenant($membership->tenant));
        $this->assertSame($before, $user->fresh()->password);
    }

    private function issue(User $actor, Tenant $tenant, Purpose $purpose, string $email = 'first-admin@example.test'): AdministratorInvite
    {
        return app(IssueAdministratorInvite::class)->execute($actor, $tenant, $purpose, 'Administrador fictício', $email, 'Solicitação de teste', 'password');
    }

    private function tokenForLastMail(): string
    {
        return parse_url(Mail::sent(AdministratorInvitationMail::class)->last()->acceptUrl, PHP_URL_FRAGMENT);
    }

    private function assertDenied(callable $action): void
    {
        try {
            $action();
            $this->fail('Expected denial.');
        } catch (AuthorizationException|ValidationException) {
            $this->addToAssertionCount(1);
        }
    }
}
