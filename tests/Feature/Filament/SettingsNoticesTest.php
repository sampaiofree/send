<?php

namespace Tests\Feature\Filament;

use App\Actions\Platform\DefineTenantOwner;
use App\Enums\PermissionKey;
use App\Filament\Support\SettingsNotices;
use App\Models\TenantIntegration;
use App\Models\TenantMembership;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Authorization\AuthorizationTestCase;

class SettingsNoticesTest extends AuthorizationTestCase
{
    private function manager(): TenantMembership
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CompanyManage);
        $this->actingAs($member->user);

        return $member;
    }

    private function channel(string $channel, ?string $result = null, bool $enabled = true): void
    {
        $testedAt = $result === null ? null : now();
        (new TenantIntegration)->forceFill([
            'channel' => $channel,
            'enabled' => $enabled,
            'configuration' => ['password' => 'FICTITIOUS'],
            'last_test_at' => $testedAt,
            'verified_at' => $result === 'success' ? $testedAt : null,
            'last_test_result' => $result,
            'last_error_code' => $result === 'failure' ? 'timeout' : null,
        ])->saveOrFail();
    }

    public function test_proposal_notice_requires_both_optional_texts_to_be_blank(): void
    {
        $this->manager();
        $notices = app(SettingsNotices::class);
        $this->assertSame('info', $notices->forNavigation()['proposal']['level']);
        $settings = TenantSetting::query()->create(['document_defaults' => [
            'footer' => 'Rodapé', 'technical_scope' => "\n\t ", 'conditions' => "\u{00A0}",
        ]]);
        $notices->forget();
        $this->assertSame('info', $notices->forNavigation()['proposal']['level']);

        foreach (['technical_scope', 'conditions'] as $field) {
            $settings->update(['document_defaults' => [$field => 'Texto definido']]);
            $notices->forget();
            $this->assertArrayNotHasKey('proposal', $notices->forNavigation());
        }
    }

    public function test_only_active_channels_need_tests_and_failure_takes_precedence(): void
    {
        $this->manager();
        $notices = app(SettingsNotices::class);
        $empty = $notices->forNavigation()['communications'];
        $this->assertSame('warning', $empty['level']);
        $this->assertStringContainsString('configure ou habilite', $empty['message']);

        $this->channel('smtp');
        $notices->forget();
        $pending = $notices->forNavigation()['communications'];
        $this->assertSame('warning', $pending['level']);
        $this->assertStringContainsString('e-mail', $pending['message']);

        $this->channel('chait', 'failure');
        $notices->forget();
        $failure = $notices->forNavigation()['communications'];
        $this->assertSame('danger', $failure['level']);
        $this->assertStringContainsString('WhatsApp', $failure['message']);
        $this->assertStringNotContainsString('e-mail', $failure['message']);
    }

    public function test_a_verified_channel_suffices_unless_another_active_channel_needs_attention(): void
    {
        $this->manager();
        $this->channel('smtp', 'success');
        $notices = app(SettingsNotices::class);
        $this->assertArrayNotHasKey('communications', $notices->forNavigation());
        $this->channel('chait', enabled: false);
        $notices->forget();
        $this->assertArrayNotHasKey('communications', $notices->forNavigation());

        TenantIntegration::query()->where('channel', 'chait')->update(['enabled' => true]);
        $notices->forget();
        $this->assertSame('warning', $notices->forNavigation()['communications']['level']);
    }

    public function test_navigation_reads_only_metadata_once_and_forget_invalidates_the_request_cache(): void
    {
        $this->manager();
        $this->channel('smtp', enabled: false);
        DB::enableQueryLog();
        try {
            $first = app(SettingsNotices::class)->forNavigation();
            $this->assertSame('warning', $first['communications']['level']);
            $this->assertSame($first, app(SettingsNotices::class)->forNavigation());
            $queries = collect(DB::getQueryLog())->pluck('query');
            $this->assertCount(1, $queries->filter(fn ($sql) => str_contains($sql, 'tenant_settings')));
            $integrations = $queries->filter(fn ($sql) => str_contains($sql, 'tenant_integrations'));
            $this->assertCount(1, $integrations);
            $this->assertStringNotContainsString('configuration', $integrations->first());
            $this->assertStringNotContainsString('*', $integrations->first());
        } finally {
            DB::disableQueryLog();
        }

        $this->channel('chait', 'success');
        app(SettingsNotices::class)->forget();
        $this->assertArrayNotHasKey('communications', app(SettingsNotices::class)->forNavigation());
    }

    public function test_notices_are_isolated_by_membership_and_recheck_the_owners_effective_permission(): void
    {
        $first = $this->manager();
        $notices = app(SettingsNotices::class);
        $this->channel('smtp', 'success');
        TenantSetting::query()->create(['document_defaults' => ['conditions' => 'Empresa A']]);
        $this->assertSame([], $notices->forNavigation());

        $other = TenantMembership::factory()->for($first->user)->create();
        app(TenantContext::class)->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $other->tenant, $other->id, 'Empresa legada', 'password');
        $this->activate($other->refresh());
        $this->assertSame(['proposal', 'communications'], array_keys($notices->forNavigation()));

        $templates = $this->roleWith([PermissionKey::MessageTemplatesManage]);
        app(TenantContext::class)->activate($other->user, $other->tenant, $templates->id);
        $this->assertSame([], $notices->forNavigation());
    }
}
