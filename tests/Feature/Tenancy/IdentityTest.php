<?php

namespace Tests\Feature\Tenancy;

use App\Enums\MembershipStatus;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Filament\Panel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class IdentityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_email_is_normalized_and_platform_admin_is_not_mass_assignable(): void
    {
        $user = User::create([
            'name' => 'Fictional User',
            'email' => '  Example@EXAMPLE.test ',
            'password' => 'password',
            'is_platform_admin' => true,
        ]);

        $this->assertSame('example@example.test', $user->email);
        $this->assertFalse($user->fresh()->is_platform_admin);
        $this->assertNotSame('password', $user->getAuthPassword());
    }

    public function test_authentication_provider_excludes_disabled_users_from_login_sessions_and_remember_tokens(): void
    {
        $active = User::factory()->create();
        $disabled = User::factory()->disabled()->create();
        $provider = Auth::guard('web')->getProvider();

        $this->assertTrue(Auth::attempt(['email' => $active->email, 'password' => 'password']));
        Auth::logout();
        $this->assertFalse(Auth::attempt(['email' => $disabled->email, 'password' => 'password']));
        $this->assertNull($provider->retrieveById($disabled->id));
        $this->assertNull($provider->retrieveByToken($disabled->id, $disabled->remember_token));
        $this->assertNotNull($provider->retrieveById($active->id));
    }

    public function test_filament_contracts_list_only_active_authorized_tenants_and_deny_admin_escalation(): void
    {
        $appPanel = Panel::make()->id('app');
        $adminPanel = Panel::make()->id('admin');

        $administrator = User::factory()->platformAdmin()->create();
        $this->assertTrue($administrator->canAccessPanel($adminPanel));
        $this->assertFalse($administrator->canAccessPanel($appPanel));

        $first = TenantMembership::factory()->create();
        $user = $first->user;
        $second = TenantMembership::factory()->for($user)->create();
        $inactive = TenantMembership::factory()->for(Tenant::factory()->inactive())->for($user)->create();
        $disabled = TenantMembership::factory()->inactive()->for($user)->create();

        $this->assertTrue($user->canAccessPanel($appPanel));
        $this->assertFalse($user->canAccessPanel($adminPanel));
        $this->assertFalse($user->canAccessPanel(Panel::make()->id('portal')));
        $this->assertEqualsCanonicalizing([$first->tenant_id, $second->tenant_id], $user->getTenants($appPanel)->pluck('id')->all());
        $this->assertTrue($user->canAccessTenant($first->tenant));
        $this->assertFalse($user->canAccessTenant($inactive->tenant));
        $this->assertFalse($user->canAccessTenant($disabled->tenant));
        $this->assertFalse($administrator->canAccessTenant($first->tenant));
        $this->assertEmpty($administrator->getTenants($adminPanel));

        $first->update(['status' => MembershipStatus::Inactive]);
        $this->assertFalse($user->canAccessTenant($first->tenant));
        User::query()->whereKey($user->id)->update(['disabled_at' => now()]);
        $this->assertFalse($user->canAccessPanel($appPanel));
        $this->assertEmpty($user->getTenants($appPanel));

        User::query()->whereKey($administrator->id)->update(['disabled_at' => now()]);
        $this->assertFalse($administrator->canAccessPanel($adminPanel));
    }
}
