<?php

namespace Tests\Feature\Tenancy;

use App\Enums\MembershipStatus;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use DOMDocument;
use DOMXPath;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Fixtures\ScopedMembershipRecord;
use Tests\Fixtures\TenantProbe;
use Tests\TestCase;

class TenantContextTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', 'tenant.context'])->prefix('test-tenants/{tenant}')->group(function () {
            Route::get('/records', fn (TenantContext $context) => [
                'tenant' => $context->tenantId(),
                'actor' => $context->actor()->getKey(),
                'membership' => $context->membership()->getKey(),
                'records' => ScopedMembershipRecord::query()->pluck('id'),
            ]);
            Route::get('/records/{record}', fn (string $tenant, ScopedMembershipRecord $record) => ['id' => $record->getKey()]);
            Route::post('/records', fn (Request $request) => ScopedMembershipRecord::create($request->only(['tenant_id', 'user_id', 'status', 'joined_at'])));
            Route::get('/component', fn () => Blade::render("@livewire('tenant-probe')"));
        });
        Route::middleware('web')->get('/test-no-context', fn () => ['records' => ScopedMembershipRecord::query()->count()]);
        Route::middleware(['web', 'tenant.context'])->get('/test-missing-tenant', fn () => ['ok' => true]);
        Livewire::component('tenant-probe', TenantProbe::class);
    }

    public function test_context_is_derived_from_the_selected_membership_and_records_are_isolated(): void
    {
        $first = TenantMembership::factory()->create();
        $second = TenantMembership::factory()->create();

        $this->actingAs($first->user)
            ->getJson('/test-tenants/'.$first->tenant->slug.'/records?tenant_id='.$second->tenant_id)
            ->assertOk()
            ->assertExactJson([
                'tenant' => $first->tenant_id,
                'actor' => $first->user_id,
                'membership' => $first->id,
                'records' => [$first->id],
            ]);

        $this->getJson('/test-tenants/'.$second->tenant->slug.'/records')->assertForbidden();
        $this->getJson('/test-tenants/'.$first->tenant->slug.'/records/'.$second->id)->assertNotFound();
        $this->getJson('/test-tenants/'.$first->tenant->slug.'/records/'.$first->id)->assertOk();
    }

    public function test_user_with_multiple_memberships_can_choose_each_context_without_leaking_between_requests(): void
    {
        $first = TenantMembership::factory()->create();
        $second = TenantMembership::factory()->for($first->user)->create();

        $this->actingAs($first->user)
            ->getJson('/test-tenants/'.$first->tenant->slug.'/records')
            ->assertJsonPath('tenant', $first->tenant_id)
            ->assertJsonPath('records', [$first->id]);

        $this->getJson('/test-no-context')->assertForbidden();
        $this->getJson('/test-tenants/'.$second->tenant->slug.'/records')
            ->assertJsonPath('tenant', $second->tenant_id)
            ->assertJsonPath('records', [$second->id]);

        $this->getJson('/test-tenants/'.$second->tenant->slug.'/records/'.$first->id)->assertNotFound();
        $this->getJson('/test-no-context')->assertForbidden();
    }

    public function test_inactive_tenant_is_denied_even_when_the_user_has_a_membership(): void
    {
        $membership = TenantMembership::factory()->create();
        $url = '/test-tenants/'.$membership->tenant->slug.'/records';

        $this->actingAs($membership->user)->getJson($url)->assertOk();
        $membership->tenant->update(['status' => TenantStatus::Inactive]);
        $this->getJson($url)->assertForbidden();
    }

    public function test_disabled_user_is_denied_even_with_a_previously_authenticated_identity(): void
    {
        $membership = TenantMembership::factory()->create();
        $url = '/test-tenants/'.$membership->tenant->slug.'/records';
        $this->actingAs($membership->user)->getJson($url)->assertOk();

        User::query()->whereKey($membership->user_id)->update(['disabled_at' => now()]);

        $this->getJson($url)->assertForbidden();
    }

    public function test_inactive_or_disabled_membership_is_denied(): void
    {
        $membership = TenantMembership::factory()->create();
        $url = '/test-tenants/'.$membership->tenant->slug.'/records';
        $this->actingAs($membership->user)->getJson($url)->assertOk();

        $membership->update(['status' => MembershipStatus::Inactive]);
        $this->getJson($url)->assertForbidden();

        $membership->update(['status' => MembershipStatus::Active, 'disabled_at' => now()]);
        $this->getJson($url)->assertForbidden();
    }

    public function test_untrusted_tenant_id_cannot_assign_the_owner_of_a_record(): void
    {
        $first = TenantMembership::factory()->create();
        $second = TenantMembership::factory()->create();
        $user = User::factory()->create();
        $url = '/test-tenants/'.$first->tenant->slug.'/records';
        $data = ['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()->toDateTimeString()];

        $this->actingAs($first->user)->postJson($url, $data + ['tenant_id' => $second->tenant_id])->assertForbidden();
        $this->assertDatabaseMissing('tenant_user', ['user_id' => $user->id]);

        $this->postJson($url, $data)->assertCreated()->assertJsonPath('tenant_id', $first->tenant_id);
        $this->assertDatabaseHas('tenant_user', ['user_id' => $user->id, 'tenant_id' => $first->tenant_id]);
    }

    public function test_missing_authorized_context_fails_closed(): void
    {
        $tenant = Tenant::factory()->create();
        $this->getJson('/test-tenants/'.$tenant->slug.'/records')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/test-missing-tenant')->assertForbidden();
        $this->getJson('/test-no-context')->assertForbidden();

        $this->expectException(AuthorizationException::class);
        ScopedMembershipRecord::query()->count();
    }

    public function test_platform_admin_without_membership_has_no_operational_access(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actingAs(User::factory()->platformAdmin()->create())
            ->getJson('/test-tenants/'.$tenant->slug.'/records')->assertForbidden();
    }

    public function test_scoped_context_cannot_be_switched_inside_a_request_and_is_forgotten_between_scopes(): void
    {
        $first = TenantMembership::factory()->create();
        $second = TenantMembership::factory()->for($first->user)->create();
        $context = app(TenantContext::class);
        $this->assertSame($context, app(TenantContext::class));
        $context->activate($first->user, $first->tenant);

        try {
            $context->activate($first->user, $second->tenant);
            $this->fail('A second tenant was accepted.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $context->activate($first->user, $first->tenant);
        $this->app->forgetScopedInstances();
        $this->assertNotSame($context, app(TenantContext::class));

        $this->expectException(AuthorizationException::class);
        app(TenantContext::class)->tenantId();
    }

    public function test_livewire_update_rechecks_membership_and_resolves_context_before_hydration(): void
    {
        $membership = TenantMembership::factory()->create();
        $this->actingAs($membership->user);

        $html = $this->get('/test-tenants/'.$membership->tenant->slug.'/component')->assertOk()->getContent();
        $document = new DOMDocument;
        @$document->loadHTML($html);
        $snapshot = (new DOMXPath($document))->query('//*[@*[name()="wire:snapshot"]]')->item(0)?->getAttribute('wire:snapshot');
        $this->assertNotEmpty($snapshot);
        $payload = ['components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => 'probe', 'params' => []]],
        ]]];

        $this->withHeader('X-Livewire', 'true')->postJson(app('livewire')->getUpdateUri(), $payload)->assertOk();
        $membership->update(['status' => MembershipStatus::Inactive]);
        $this->postJson(app('livewire')->getUpdateUri(), $payload)->assertForbidden();
        $this->getJson('/test-no-context')->assertForbidden();
    }
}
