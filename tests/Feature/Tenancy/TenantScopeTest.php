<?php

namespace Tests\Feature\Tenancy;

use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Fixtures\ScopedMembershipRecord;
use Tests\TestCase;

class TenantScopeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_reads_and_bulk_updates_are_scoped_and_cannot_reassign_tenant_id(): void
    {
        $first = TenantMembership::factory()->create();
        $second = TenantMembership::factory()->create();
        $context = app(TenantContext::class);
        $context->activate($first->user, $first->tenant);

        $this->assertSame([$first->id], ScopedMembershipRecord::query()->pluck('id')->all());
        $this->assertNull(ScopedMembershipRecord::find($second->id));
        $this->assertSame(0, ScopedMembershipRecord::query()->whereKey($second->id)->update(['status' => 'inactive']));
        $this->assertSame(0, ScopedMembershipRecord::query()->whereKey($second->id)->forceDelete());

        $this->assertDenied(fn () => ScopedMembershipRecord::query()->update(['tenant_id' => $second->tenant_id]));
        $this->assertDenied(fn () => ScopedMembershipRecord::query()->increment('tenant_id'));
        $this->assertDenied(fn () => ScopedMembershipRecord::query()->upsert([['id' => $second->id, 'status' => 'inactive']], ['id']));
        $this->assertDenied(fn () => ScopedMembershipRecord::query()->insert(['tenant_id' => $second->tenant_id, 'user_id' => User::factory()->create()->id]));

        $this->assertDatabaseHas('tenant_user', ['id' => $first->id, 'tenant_id' => $first->tenant_id, 'status' => 'active']);
        $this->assertDatabaseHas('tenant_user', ['id' => $second->id, 'tenant_id' => $second->tenant_id, 'status' => 'active']);
    }

    public function test_model_instances_cannot_be_moved_or_reused_to_mutate_another_context(): void
    {
        $first = TenantMembership::factory()->create();
        $second = TenantMembership::factory()->create();
        $context = app(TenantContext::class);
        $context->activate($first->user, $first->tenant);
        $record = ScopedMembershipRecord::findOrFail($first->id);

        $this->assertDenied(fn () => $record->fill(['tenant_id' => $second->tenant_id]));
        $record->tenant_id = $second->tenant_id;
        $this->assertDenied(fn () => $record->saveQuietly());
        $record->tenant_id = $first->tenant_id;

        $context->clear();
        $context->activate($second->user, $second->tenant);
        $record->status = 'inactive';

        $this->assertDenied(fn () => $record->saveQuietly());
        $this->assertDenied(fn () => $record->deleteQuietly());
        $this->assertDenied(fn () => $record->refresh());
        $this->assertDenied(fn () => $record->fresh());
        $this->assertNull($record->newQueryForRestoration($first->id)->first());
        $this->assertDatabaseHas('tenant_user', ['id' => $first->id, 'tenant_id' => $first->tenant_id, 'status' => 'active']);
    }

    public function test_reads_and_writes_without_context_are_rejected_including_quiet_creation(): void
    {
        $user = User::factory()->create();
        $record = new ScopedMembershipRecord(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);

        $this->assertDenied(fn () => ScopedMembershipRecord::query()->count());
        $this->assertDenied(fn () => $record->saveQuietly());
        $this->assertDenied(fn () => ScopedMembershipRecord::query()->insert(['user_id' => $user->id]));
        $this->assertDenied(fn () => ScopedMembershipRecord::query()->whereKey(1)->forceDelete());
        $this->assertDatabaseMissing('tenant_user', ['user_id' => $user->id]);
    }

    public function test_direct_assignment_of_a_different_tenant_is_rejected_and_valid_creation_is_stamped(): void
    {
        $membership = TenantMembership::factory()->create();
        $other = TenantMembership::factory()->create();
        $user = User::factory()->create();
        app(TenantContext::class)->activate($membership->user, $membership->tenant);

        $record = new ScopedMembershipRecord(['user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        $record->tenant_id = $other->tenant_id;
        $this->assertDenied(fn () => $record->saveQuietly());

        $record->tenant_id = $membership->tenant_id;
        $this->assertTrue($record->saveQuietly());
        $this->assertSame($membership->tenant_id, $record->fresh()->tenant_id);
    }

    private function assertDenied(Closure $action): void
    {
        try {
            $action();
            $this->fail('Operation should have been denied.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
    }
}
