<?php

namespace Tests\Feature\Numbering;

use App\Actions\Numbering\SaveDocumentSequence;
use App\Enums\PermissionKey;
use App\Enums\TenantStatus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Services\Numbering\DocumentNumberAllocator;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class DocumentNumberConcurrencyTest extends TestCase
{
    public function test_independent_mysql_connections_serialize_first_period_and_idempotent_retries(): void
    {
        // Committed test-only fixture so independent processes can see it.
        // The isolated tenant is deactivated at the end, preserving reservations.
        $this->seed(PermissionSeeder::class);
        $tenant = Tenant::factory()->create(['slug' => 'test-numbering-'.Str::lower(Str::random(20)), 'legal_name' => 'Concorrência Fictícia DEV-013']);
        $member = TenantMembership::factory()->for($tenant)->create();
        $context = app(TenantContext::class);
        $context->activate($member->user, $tenant);
        $role = Role::factory()->create();
        RolePermission::query()->create([
            'role_id' => $role->id,
            'permission_id' => Permission::query()->where('key', PermissionKey::NumberingManage->value)->sole()->id,
        ]);
        TenantUserRole::query()->create(['role_id' => $role->id, 'tenant_user_id' => $member->id]);
        $sequence = app(SaveDocumentSequence::class)->execute($member->user, null, [
            'document_type' => 'certificate', 'series_key' => 'demo-concurrency', 'prefix' => 'DEMO-CONC-', 'suffix' => null,
            'year_format' => 'none', 'reset_annually' => false, 'padding' => 5, 'initial_counter' => 100, 'active' => true,
        ]);
        $keys = ['demo-concurrent-a', 'demo-concurrent-b', 'demo-concurrent-c', 'demo-concurrent-d', 'demo-concurrent-shared', 'demo-concurrent-shared'];
        $processes = [];
        try {
            DB::beginTransaction();
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            foreach ($keys as $key) {
                $process = new Process([
                    PHP_BINARY, base_path('tests/Fixtures/numbering-worker.php'), $tenant->slug,
                    (string) $member->user_id, (string) $sequence->id, $key,
                ], base_path(), ['APP_ENV' => 'testing'], timeout: 30);
                $process->start();
                $processes[] = $process;
            }

            // Workers establish their separate DB connections before the lock
            // is released. None can finish allocation while it is held.
            $deadline = microtime(true) + 15;
            do {
                $ready = collect($processes)->every(fn (Process $process) => str_contains($process->getOutput(), 'READY:'));
                if (! $ready) {
                    usleep(50_000);
                }
            } while (! $ready && microtime(true) < $deadline);
            $this->assertTrue($ready, 'Workers did not reach the lock barrier.');
            foreach ($processes as $process) {
                $this->assertTrue($process->isRunning());
                $this->assertStringNotContainsString('RESULT:', $process->getOutput());
            }
            DB::commit();

            $results = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                $this->assertMatchesRegularExpression('/RESULT:\{.+\}/', $process->getOutput());
                preg_match('/RESULT:(\{.+\})/', $process->getOutput(), $matches);
                $results[] = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
            }

            $this->assertCount(6, array_unique(array_column($results, 'connection')));
            $this->assertCount(5, array_unique(array_column($results, 'id')));
            $this->assertCount(5, array_unique(array_column($results, 'number')));
            $counters = array_values(array_unique(array_column($results, 'counter')));
            sort($counters);
            $this->assertSame([100, 101, 102, 103, 104], $counters);
            $this->assertSame(1, $sequence->counters()->count());
            $this->assertSame(104, $sequence->counters()->sole()->last_allocated);

            $shared = $sequence->numbers()->where('request_key', 'demo-concurrent-shared')->sole();
            $allocator = app(DocumentNumberAllocator::class);
            $allocator->abandon($member->user, $shared, 'Reserva fictícia abandonada após concorrência');
            $this->assertSame($shared->id, $allocator->reserve($member->user, $sequence, 'demo-concurrent-shared')->id);
            $this->assertSame(105, $allocator->reserve($member->user, $sequence, 'demo-concurrent-next')->counter_value);
            $this->assertSame(6, $sequence->numbers()->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
            $context->clear();
            $member->user->update(['disabled_at' => now()]);
            $tenant->update(['status' => TenantStatus::Inactive]);
        }
    }
}
