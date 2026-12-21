<?php

namespace Tests\Feature\Platform;

use App\Actions\Platform\IssueAdministratorInvite;
use App\Enums\AdministratorInvitePurpose;
use App\Mail\AdministratorInvitationMail;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class OwnerConcurrencyTest extends TestCase
{
    public function test_two_mysql_connections_claiming_the_initial_invite_create_one_owner(): void
    {
        Mail::fake();
        $tenant = Tenant::factory()->create();
        $operator = User::factory()->platformAdmin()->create();
        $email = 'test-owner-'.Str::uuid().'@example.test';
        $workers = [];
        try {
            app(IssueAdministratorInvite::class)->execute($operator, $tenant, AdministratorInvitePurpose::Provision, 'Teste', $email, 'Teste de concorrência', 'password');
            $token = parse_url(Mail::sent(AdministratorInvitationMail::class)->sole()->acceptUrl, PHP_URL_FRAGMENT);
            DB::beginTransaction();
            Tenant::whereKey($tenant->id)->lockForUpdate()->sole();
            foreach ([1, 2] as $index) {
                $worker = new Process([PHP_BINARY, base_path('tests/Fixtures/owner-claim-worker.php')], base_path(),
                    ['APP_ENV' => 'testing'], json_encode([$token, $email], JSON_THROW_ON_ERROR), 30);
                $worker->start();
                $workers[] = $worker;
            }
            $connections = [];
            foreach ($workers as $worker) {
                $this->assertTrue($worker->waitUntil(fn ($type, $out) => str_contains($out, 'READY:')), $worker->getErrorOutput());
                $this->assertTrue($worker->isRunning());
                $connections[] = trim($worker->getOutput());
            }
            $this->assertCount(2, array_unique($connections));
            DB::commit();
            $results = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $results[] = Str::after($worker->getOutput(), "\n");
            }
            $this->assertEqualsCanonicalizing(['DENIED', 'ACCEPTED'], $results);
            $this->assertSame($tenant->memberships()->sole()->id, $tenant->fresh()->owner_membership_id);
            $this->assertSame(3, DB::table('roles')->where('tenant_id', $tenant->id)->count());
            $this->assertSame(1, DB::table('activity_logs')->where('tenant_id', $tenant->id)->where('action', 'tenant.owner_defined')->count());
        } finally {
            if (DB::transactionLevel()) {
                DB::rollBack();
            }
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(1);
                }
            }
            // Isolate the committed fixture without erasing its audit trail.
            $operator->forceFill(['is_platform_admin' => false, 'disabled_at' => now()])->save();
            $tenant->update(['status' => 'inactive']);
        }
    }
}
