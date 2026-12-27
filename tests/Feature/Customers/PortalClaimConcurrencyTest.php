<?php

namespace Tests\Feature\Customers;

use App\Actions\Customers\ManageCustomers;
use App\Actions\Portal\ManageCustomerPortal;
use App\Enums\PermissionKey;
use App\Enums\TenantStatus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PortalClaimConcurrencyTest extends TestCase
{
    public function test_only_one_parallel_claim_can_activate_a_contact(): void
    {
        $this->assertSame('send_test', DB::connection()->getDatabaseName());
        $this->seed(PermissionSeeder::class);
        $suffix = Str::lower(Str::random(20));
        $email = 'race-'.$suffix.'@example.test';
        $tenant = Tenant::factory()->create(['slug' => 'empresa-test-claim-'.$suffix]);
        $member = TenantMembership::factory()->for($tenant)->create();
        $context = app(TenantContext::class);
        $workers = [];
        try {
            $context->activate($member->user, $tenant);
            $role = Role::factory()->create();
            RolePermission::query()->create(['role_id' => $role->id, 'permission_id' => Permission::where('key', PermissionKey::CustomersManage->value)->sole()->id]);
            TenantUserRole::query()->create(['role_id' => $role->id, 'tenant_user_id' => $member->id]);
            $registry = app(ManageCustomers::class);
            $customer = $registry->save($member->user, null, ['legal_name' => 'Cliente fictício', 'person_type' => 'company', 'primary_address' => ['city' => 'Rio de Janeiro']]);
            $contact = $registry->saveContact($member->user, $customer, null, ['name' => 'Contato fictício', 'email' => $email]);
            $token = parse_url(app(ManageCustomerPortal::class)->issue($member->user, $customer, $contact), PHP_URL_FRAGMENT);

            // Block both independent connections until each has reached activation.
            DB::beginTransaction();
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            for ($i = 0; $i < 2; $i++) {
                $worker = new Process([PHP_BINARY, base_path('tests/Fixtures/portal-claim-worker.php'), $tenant->slug], base_path(), ['APP_ENV' => 'testing'], input: $token, timeout: 30);
                $worker->start();
                $workers[] = $worker;
            }
            $connections = [];
            foreach ($workers as $worker) {
                $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, 'READY:')), $worker->getErrorOutput());
                $connections[] = trim($worker->getOutput());
            }
            $this->assertCount(2, array_unique($connections));
            DB::commit();
            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
                $results[] = trim(Str::after($worker->getOutput(), PHP_EOL));
            }
            $this->assertEqualsCanonicalizing(['CLAIMED', 'REJECTED'], $results);
            $link = $customer->portalUsers()->sole();
            $this->assertSame($link->id, $customer->portalInvites()->sole()->claimed_portal_link_id);
            $this->assertSame($contact->id, $link->customer_contact_id);
            $this->assertEquals(1, DB::table('activity_logs')->where('tenant_id', $tenant->id)->where('action', 'customer_portal_invite.claimed')->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(1);
                }
            }
            $context->clear();
            User::where('email', $email)->update(['disabled_at' => now()]);
            $member->user->forceFill(['disabled_at' => now()])->save();
            $tenant->update(['status' => TenantStatus::Inactive]);
        }
    }
}
