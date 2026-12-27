<?php

namespace Tests\Feature\Authorization;

use App\Actions\Authorization\ManageTechnicalAuthorization;
use App\Enums\PermissionKey as Key;
use App\Enums\TechnicalClassification as Classification;
use App\Models\Service;
use App\Models\TechnicalAuthorization;
use App\Models\TenantMembership;
use App\Services\Authorization\TechnicalAuthorizationResolver;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TechnicalAuthorizationTest extends AuthorizationTestCase
{
    public function test_administrator_and_signatory_permission_alone_cannot_approve(): void
    {
        $membership = TenantMembership::factory()->withServiceApproval()->create();
        $this->activate($membership);
        $this->roleFor($membership, ...Key::cases());
        $service = Service::factory()->create();

        $this->assertTrue($membership->user->hasPermission(Key::CertificatesApprove));
        $this->assertFalse(Gate::forUser($membership->user)->allows(Key::CertificatesApprove->value));
        $this->assertFalse(Gate::forUser($membership->user)->allows(Key::CertificatesApprove->value, [$service, Classification::NonAccredited]));
        $this->assertNull(app(TechnicalAuthorizationResolver::class)->current($membership->user, $service, Classification::NonAccredited));
    }

    public function test_approval_requires_the_operational_permission_and_the_exact_service_and_classification(): void
    {
        $membership = TenantMembership::factory()->withServiceApproval()->create();
        $this->activate($membership);
        $service = Service::factory()->create();
        $otherService = Service::factory()->create();
        $authorisation = TechnicalAuthorization::factory()->for($service)->create();
        $gate = Gate::forUser($membership->user);

        $this->assertFalse($gate->allows(Key::CertificatesApprove->value, [$service, Classification::NonAccredited]));
        $this->roleFor($membership, Key::CertificatesApprove);
        $this->assertTrue($gate->allows(Key::CertificatesApprove->value, [$service, Classification::NonAccredited]));
        $this->assertFalse($gate->allows(Key::CertificatesApprove->value, [$service, Classification::Accredited]));
        $this->assertFalse($gate->allows(Key::CertificatesApprove->value, [$otherService, Classification::NonAccredited]));
        $this->assertSame($authorisation->id, app(TechnicalAuthorizationResolver::class)->current($membership->user, $service, Classification::NonAccredited)->id);
    }

    public function test_expired_future_revoked_and_unconfirmed_scope_authorizations_are_denied(): void
    {
        $this->travelTo(Carbon::parse('2026-12-18 01:30:00', 'UTC'));
        $membership = TenantMembership::factory()->withServiceApproval()->create();
        $this->activate($membership);
        $this->roleFor($membership, Key::CertificatesApprove);
        $service = Service::factory()->create();
        $gate = Gate::forUser($membership->user);

        TechnicalAuthorization::factory()->for($service)->expired()->create();
        TechnicalAuthorization::factory()->for($service)->state([
            'valid_from' => now($membership->tenant->timezone)->addDay()->toDateString(),
            'valid_until' => now($membership->tenant->timezone)->addWeek()->toDateString(),
        ])->create();
        TechnicalAuthorization::factory()->for($service)->revoked()->create();
        TechnicalAuthorization::factory()->for($service)->state(['scope_notes' => 'Somente faixa específica, pendente de avaliação'])->create();

        $this->assertFalse($gate->allows(Key::CertificatesApprove->value, [$service, Classification::NonAccredited]));
        $this->assertSame(4, TechnicalAuthorization::query()->count());
        $this->travelBack();
    }

    public function test_validity_dates_are_inclusive_in_the_tenant_timezone_and_are_rechecked(): void
    {
        // 01:30 UTC on the 18th is still the 17th in São Paulo.
        $this->travelTo(Carbon::parse('2026-12-18 01:30:00', 'UTC'));
        $membership = TenantMembership::factory()->withServiceApproval()->create();
        $this->activate($membership);
        $this->roleFor($membership, Key::CertificatesApprove);
        $service = Service::factory()->create();
        TechnicalAuthorization::factory()->for($service)->state(['valid_from' => '2026-12-17', 'valid_until' => '2026-12-17'])->create();

        $gate = Gate::forUser($membership->user);
        $this->assertTrue($gate->allows(Key::CertificatesApprove->value, [$service, Classification::NonAccredited]));

        $this->travelTo(Carbon::parse('2026-12-18 03:00:00', 'UTC'));
        $this->assertFalse($gate->allows(Key::CertificatesApprove->value, [$service, Classification::NonAccredited]));
        $this->travelBack();
    }

    public function test_grant_and_revocation_require_a_separate_privilege_and_preserve_the_grant_record(): void
    {
        $manager = TenantMembership::factory()->withServiceApproval()->create();
        $signer = TenantMembership::factory()->for($manager->tenant)->create();
        $this->activate($manager);
        $this->roleFor($manager, Key::TechnicalAuthorizationsManage);
        $this->roleFor($signer, Key::CertificatesApprove);
        $service = Service::factory()->create();
        $actions = app(ManageTechnicalAuthorization::class);
        $today = now($manager->tenant->timezone)->toDateString();

        $this->assertDenied(fn () => $actions->grant($manager->user, $manager, $service, Classification::Accredited, $today));

        $authorization = $actions->grant($manager->user, $signer, $service, Classification::Accredited, $today);
        $this->assertSame($manager->id, $authorization->granted_by_membership_id);
        $this->assertSame($signer->id, $authorization->tenant_user_id);
        $this->assertSame($service->id, $authorization->service_id);
        $this->assertFalse(Gate::forUser($manager->user)->allows(Key::CertificatesApprove->value, [$service, Classification::Accredited]));

        $this->activate($signer);
        $this->assertTrue(Gate::forUser($signer->user)->allows(Key::CertificatesApprove->value, [$service, Classification::Accredited]));
        $this->assertDenied(fn () => $actions->grant($signer->user, $manager, $service, Classification::Accredited, $today));
        $this->assertDenied(fn () => $actions->revoke($signer->user, $authorization));

        $this->activate($manager);
        $actions->revoke($manager->user, $authorization);
        $authorization->refresh();
        $this->assertNotNull($authorization->revoked_at);
        $revokedAt = $authorization->getRawOriginal('revoked_at');

        $actions->revoke($manager->user, $authorization);
        $this->assertSame($revokedAt, $authorization->fresh()->getRawOriginal('revoked_at'));
        $authorization->revoked_at = null;
        $this->assertDenied(fn () => $authorization->saveQuietly());
        $this->assertDenied(fn () => $authorization->delete());
        $this->assertDenied(fn () => TechnicalAuthorization::query()->whereKey($authorization->id)->update(['revoked_at' => null]));
        $this->assertDenied(fn () => TechnicalAuthorization::query()->whereKey($authorization->id)->update(['valid_until' => '2099-12-31']));
        $this->assertDenied(fn () => TechnicalAuthorization::query()->whereKey($authorization->id)->delete());

        $this->activate($signer);
        $this->assertFalse(Gate::forUser($signer->user)->allows(Key::CertificatesApprove->value, [$service, Classification::Accredited]));
        $this->assertDatabaseHas('technical_authorizations', [
            'id' => $authorization->id,
            'tenant_user_id' => $signer->id,
            'granted_by_membership_id' => $manager->id,
        ]);
    }

    public function test_grant_action_rejects_cross_tenant_references_inactive_target_and_invalid_dates(): void
    {
        $manager = TenantMembership::factory()->withServiceApproval()->create();
        $target = TenantMembership::factory()->for($manager->tenant)->create();
        $foreign = TenantMembership::factory()->withServiceApproval()->create();

        $this->activate($foreign);
        $foreignService = Service::factory()->create();
        $this->activate($manager);
        $this->roleFor($manager, Key::TechnicalAuthorizationsManage, Key::CertificatesApprove);
        $localService = Service::factory()->create();
        $actions = app(ManageTechnicalAuthorization::class);
        $today = now()->toDateString();

        $this->assertDenied(fn () => $actions->grant($manager->user, $target, $foreignService, Classification::Accredited, $today));
        $this->assertDenied(fn () => $actions->grant($manager->user, $foreign, $localService, Classification::Accredited, $today));
        $this->assertFalse(Gate::forUser($manager->user)->allows(Key::CertificatesApprove->value, [$foreignService, Classification::Accredited]));

        $target->update(['disabled_at' => now()]);
        $this->assertDenied(fn () => $actions->grant($manager->user, $target, $localService, Classification::Accredited, $today));
        $target->update(['disabled_at' => null]);

        try {
            $actions->grant($manager->user, $target, $localService, Classification::Accredited, $today, now()->subDay()->toDateString());
            $this->fail('The inverted date interval should have been rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('valid_until', $exception->errors());
        }

        $this->assertSame(0, TechnicalAuthorization::query()->count());
    }

    public function test_disabling_membership_invalidates_an_otherwise_current_technical_authorization(): void
    {
        $membership = TenantMembership::factory()->withServiceApproval()->create();
        $this->activate($membership);
        $this->roleFor($membership, Key::CertificatesApprove);
        $service = Service::factory()->create();
        TechnicalAuthorization::factory()->for($service)->create();

        $gate = Gate::forUser($membership->user);
        $this->assertTrue($gate->allows(Key::CertificatesApprove->value, [$service, Classification::NonAccredited]));

        $membership->update(['disabled_at' => now()]);
        $this->assertFalse($gate->allows(Key::CertificatesApprove->value, [$service, Classification::NonAccredited]));
    }
}
