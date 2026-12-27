<?php

namespace Tests\Feature\Authorization;

use App\Actions\Authorization\ChangeCertificateApprovalMode;
use App\Actions\Authorization\ManageTechnicalAuthorization;
use App\Actions\Platform\DefineTenantOwner;
use App\Enums\PermissionKey as Key;
use App\Enums\TechnicalClassification;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

class CertificateApprovalModeTest extends AuthorizationTestCase
{
    private TenantMembership $owner;

    private ChangeCertificateApprovalMode $change;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = TenantMembership::factory()->create();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $this->owner->tenant, $this->owner->id, 'Empresa fictícia', 'password');
        $this->activate($this->owner);
        $this->change = app(ChangeCertificateApprovalMode::class);
    }

    public function test_profile_applies_to_both_classifications_and_multiple_services_only_for_authorized_members(): void
    {
        $this->assertTrue($this->owner->tenant->fresh()->usesProfileCertificateApproval());
        $service = Service::factory()->create();
        $second = Service::factory()->create();
        $member = TenantMembership::factory()->for($this->owner->tenant)->create();
        $this->assertTrue($this->owner->user->can(Key::CertificatesApprove->value, [$service, TechnicalClassification::Accredited]));
        $this->activate($member);
        $this->assertFalse($member->user->can(Key::CertificatesApprove->value, [$service, TechnicalClassification::Accredited]));
        $this->roleFor($member, Key::CertificatesApprove);
        foreach ([$service, $second] as $item) {
            foreach (TechnicalClassification::cases() as $classification) {
                $this->assertTrue($member->user->can(Key::CertificatesApprove->value, [$item, $classification]));
            }
        }
        $other = TenantMembership::factory()->for($member->user)->create();
        $this->activate($other);
        $this->roleFor($other, Key::CertificatesApprove);
        $this->assertFalse($other->user->can(Key::CertificatesApprove->value, [$service, TechnicalClassification::Accredited]));
    }

    public function test_only_full_owner_can_confirm_and_grants_are_preserved_when_switching_back(): void
    {
        $actor = $this->owner->user;
        $tenant = $this->owner->tenant;
        $employee = TenantMembership::factory()->for($tenant)->create();
        $profile = $this->roleFor($employee, Key::TechnicalAuthorizationsManage, Key::CertificatesApprove);
        $service = Service::factory()->create();
        $preview = $this->change->preview($actor, 'service');
        $this->assertSame(2, $preview['professionals']);
        $this->activate($employee);
        $this->assertDenied(fn () => $this->change->execute($employee->user, 'service', $preview['token']));
        $this->activate($this->owner);
        app(TenantContext::class)->activate($actor, $tenant, $profile->id);
        $this->assertDenied(fn () => $this->change->execute($actor, 'service', $preview['token']));
        $this->assertDenied(fn () => Tenant::whereKey($tenant->id)->update(['certificate_approval_mode' => 'service']));
        $this->activate($this->owner);
        $this->change->execute($actor, 'service', $preview['token']);
        $this->assertFalse($actor->can(Key::CertificatesApprove->value, [$service, TechnicalClassification::Accredited]));
        $manage = app(ManageTechnicalAuthorization::class);
        $grant = $manage->grant($actor, $employee, $service, TechnicalClassification::Accredited, '2025-01-01');
        $this->change->execute($actor, 'profile', $this->change->preview($actor, 'profile')['token']);
        $this->assertDenied(fn () => $manage->revoke($actor, $grant));
        $this->assertDenied(fn () => $manage->grant($actor, $employee, $service, TechnicalClassification::NonAccredited, '2025-01-01'));
        $this->change->execute($actor, 'service', $this->change->preview($actor, 'service')['token']);
        $this->assertSame(4, $tenant->fresh()->certificate_approval_version);
        $this->assertDatabaseHas('activity_logs', ['tenant_id' => $tenant->id, 'action' => 'certificate.approval_mode_changed', 'actor_user_id' => $actor->id]);
        $this->activate($employee);
        $this->assertTrue($employee->user->can(Key::CertificatesApprove->value, [$service, TechnicalClassification::Accredited]));
        $this->assertFalse($employee->user->can(Key::CertificatesApprove->value, [$service, TechnicalClassification::NonAccredited]));
    }

    public function test_change_in_affected_members_requires_fresh_confirmation(): void
    {
        $actor = $this->owner->user;
        $preview = $this->change->preview($actor, 'service');
        $this->roleFor(TenantMembership::factory()->for($this->owner->tenant)->create(), Key::CertificatesApprove);
        try {
            $this->change->execute($actor, 'service', $preview['token']);
            $this->fail('A confirmação antiga deveria ser recusada.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('mode', $error->errors());
        }
        $this->assertTrue($this->owner->tenant->fresh()->usesProfileCertificateApproval());
    }
}
