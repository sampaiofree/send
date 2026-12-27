<?php

namespace Tests\Feature\Certificates;

use App\Actions\Certificates\ArchiveQr;
use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Enums\DocumentType;
use App\Enums\PermissionKey;
use App\Enums\TenantStatus;
use App\Models\Certificate;
use App\Models\Customer;
use App\Models\DocumentNumber;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\StoredFile;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ArchiveConcurrencyTest extends TestCase
{
    public function test_parallel_archive_imports_keep_one_identity_and_one_current_revision(): void
    {
        $this->runRace(false);
    }

    public function test_two_different_documents_cannot_consume_the_same_qr(): void
    {
        $this->runRace(true);
    }

    private function runRace(bool $sharedQr): void
    {
        $this->seed(PermissionSeeder::class);
        $tenant = Tenant::factory()->create(['slug' => 'test-archive-'.Str::lower(Str::random(20))]);
        $members = TenantMembership::factory()->count(2)->for($tenant)->create();
        $member = $members->first();
        $actor = $member->user;
        $context = app(TenantContext::class);
        $context->activate($actor, $tenant);
        $workers = [];
        try {
            $role = Role::factory()->create();
            foreach ([PermissionKey::CertificatesImportExisting, PermissionKey::NumberingManage] as $permission) {
                RolePermission::factory()->for($role)->for(Permission::where('key', $permission->value)->sole())->create();
            }
            foreach ($members as $technician) {
                TenantUserRole::factory()->for($role)->for($technician, 'membership')->create();
            }
            $customer = new Customer(['person_type' => 'company', 'legal_name' => 'Cliente fictício']);
            $customer->internal_code = 'CLI-DEMO';
            $customer->save();
            app(ConfigureDocumentNumbering::class)->execute($actor, DocumentType::Certificate, ['default' => ['initial_counter' => 5001]]);

            $reservation = $sharedQr ? app(ArchiveQr::class)->reserve($actor) : null;
            DB::beginTransaction();
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            foreach ($members as $index => $technician) {
                $worker = new Process([PHP_BINARY, base_path('tests/Fixtures/archive-worker.php'), $tenant->slug,
                    (string) ($sharedQr ? $actor->id : $technician->user_id), (string) $customer->id,
                    (string) $reservation?->id, (string) ($sharedQr ? 104 + $index : 104)], base_path(), ['APP_ENV' => 'testing'], timeout: 30);
                $worker->start();
                $workers[] = $worker;
            }
            foreach ($workers as $worker) {
                $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, 'READY')), $worker->getErrorOutput());
                $this->assertTrue($worker->isRunning());
            }
            DB::commit();
            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
                $results[] = trim(explode('RESULT:', $worker->getOutput())[1]);
            }
            sort($results);
            $this->assertSame($sharedQr ? ['imported', 'used'] : ['duplicate', 'imported'], $results);
            $certificate = Certificate::sole();
            if ($reservation) {
                $this->assertSame($certificate->current_published_revision_id, $reservation->refresh()->certificate_revision_id);
            }
            $this->assertSame($certificate->revisions()->sole()->id, $certificate->current_published_revision_id);
            $this->assertSame(1, DocumentNumber::query()->count());
            $this->assertSame(1, StoredFile::query()->count());
        } finally {
            if (DB::transactionLevel()) {
                DB::rollBack();
            }
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(1);
                }
            }
            $context->clear();
            foreach ($members as $technician) {
                $technician->user->forceFill(['disabled_at' => now()])->save();
            }
            $tenant->update(['status' => TenantStatus::Inactive]);
        }
    }
}
