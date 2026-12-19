<?php

namespace Tests\Feature\Files;

use App\Actions\Authorization\SaveRole;
use App\Enums\PermissionKey;
use App\Filament\Pages\AuditHistory;
use App\Jobs\Middleware\WithTenantContext;
use App\Models\ActivityLog;
use App\Models\TenantMembership;
use App\Services\Audit\ActivityRecorder;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;

class AuditAndJobTest extends AuthorizationTestCase
{
    public function test_audit_omits_credentials_and_role_description_and_is_read_only(): void
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::RolesManage);
        $role = app(SaveRole::class)->execute($member->user, null, 'Test', 'secret-description', true, []);
        Event::dispatch(new Failed('web', $member->user, ['password' => 'secret-password', 'token' => 'secret-token']));
        $logs = ActivityLog::query()->get();
        $this->assertStringNotContainsString('secret-', $logs->toJson());
        $log = $logs->firstWhere('action', 'role.created');
        $this->assertSame($role->id, $log->subject_id);
        $this->assertSame($member->id, $log->actor_membership_id);
        $this->assertDenied(fn () => $log->forceFill(['action' => 'changed'])->save());
        $this->assertDenied(fn () => $log->delete());
        $this->assertDenied(fn () => ActivityLog::query()->whereKey($log->id)->update(['action' => 'changed']));
        $this->assertDenied(fn () => ActivityLog::query()->whereKey($log->id)->delete());
    }

    public function test_administrative_audit_is_scoped_and_read_only(): void
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::AuditView);
        $audit = app(ActivityRecorder::class);
        $audit->current($member->user, 'test.tenant_a', 'tenant', $member->tenant_id, ['status' => 'active'], ['status' => 'inactive', 'private_notes' => 'INTERNAL-PRIVATE-TEST']);
        $record = ActivityLog::query()->where('action', 'test.tenant_a')->sole();
        $other = TenantMembership::factory()->for($member->user)->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::CompanyManage);
        $audit->current($other->user, 'test.foreign_audit', 'tenant', $other->tenant_id);
        $foreign = ActivityLog::query()->where('action', 'test.foreign_audit')->sole();
        $this->actingAs($member->user)->get('/app/'.$other->tenant->slug.'/settings/audit')->assertForbidden();
        $this->get('/app/'.$member->tenant->slug.'/settings/audit')->assertOk()->assertSee('test.tenant_a')->assertDontSee('test.foreign_audit')->assertDontSee('INTERNAL-PRIVATE-TEST');
        $this->activate($member);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $page = Livewire::test(AuditHistory::class)->assertCanSeeTableRecords([$record])->assertCanNotSeeTableRecords([$foreign]);
        $page->filterTable('action', 'test.foreign_audit')->assertCanNotSeeTableRecords([$record, $foreign]);
        $page->filterTable('action', 'test.tenant_a')->assertCanSeeTableRecords([$record]);
        $page->mountAction(TestAction::make('details')->table($record))->assertActionMounted(TestAction::make('details')->table($record));
        $content = $page->instance()->getMountedAction()->getModalContent()->render();
        $this->assertStringContainsString('Situação', $content);
        $this->assertStringNotContainsString('INTERNAL-PRIVATE-TEST', $content);
    }

    public function test_consecutive_jobs_and_failure_clear_context(): void
    {
        $first = TenantMembership::factory()->create();
        $second = TenantMembership::factory()->create();
        $context = app(TenantContext::class);
        foreach ([$first, $second] as $member) {
            $middleware = new WithTenantContext($member->tenant_id, $member->user_id);
            $middleware->handle(new \stdClass, function () use ($context, $member) {
                $this->assertSame($member->tenant_id, $context->tenantId());
            });
            $this->assertDenied(fn () => $context->tenantId());
        }
        $this->assertDenied(fn () => (new WithTenantContext($first->tenant_id, $second->user_id))->handle(new \stdClass, fn () => $this->fail()));
        $this->assertDenied(fn () => $context->tenantId());
    }
}
