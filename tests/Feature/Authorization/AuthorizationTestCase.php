<?php

namespace Tests\Feature\Authorization;

use App\Enums\PermissionKey;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\TenantIntegration;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Services\Integrations\SmtpDelivery;
use App\Services\Tenancy\TenantContext;
use Closure;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

abstract class AuthorizationTestCase extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    protected function captureCompanyMail(?string $rejected = null): ArrayTransport
    {
        config(['app.url' => 'https://localhost']);
        $row = new TenantIntegration;
        $testedAt = now();
        $row->forceFill(['channel' => 'smtp', 'enabled' => true, 'verified_at' => $testedAt, 'last_test_at' => $testedAt,
            'last_test_result' => 'success', 'configuration' => [
                'host' => 'smtp.example.com', 'port' => 465, 'encryption' => 'tls', 'username' => 'test',
                'password' => 'FICTITIOUS', 'from_name' => 'Equipe', 'from_address' => 'equipe@example.com',
            ]])->save();
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $transport->flush();
        $this->mock(SmtpDelivery::class)
            ->shouldReceive('send')->andReturnUsing(function ($settings, $message) use ($transport, $rejected) {
                $this->assertSame('smtp.example.com', $settings['host']);
                $this->assertSame('equipe@example.com', $message->getFrom()[0]->getAddress());
                if ($message->getTo()[0]->getAddress() === $rejected) {
                    throw new \RuntimeException('SMTP rejected');
                }
                $transport->send($message);
            });

        return $transport;
    }

    protected function activate(TenantMembership $membership): void
    {
        $context = app(TenantContext::class);
        $context->clear();
        $context->activate($membership->user, $membership->tenant);
    }

    protected function roleFor(TenantMembership $membership, PermissionKey ...$keys): Role
    {
        $role = $this->roleWith($keys);
        TenantUserRole::factory()->for($role)->for($membership, 'membership')->create();

        return $role;
    }

    protected function roleWith(array $keys): Role
    {
        $role = Role::factory()->create();

        foreach ($keys as $key) {
            RolePermission::factory()->for($role)->for(Permission::query()->where('key', $key->value)->firstOrFail())->create();
        }

        return $role;
    }

    protected function assertDenied(Closure $action): void
    {
        try {
            $action();
            $this->fail('The operation should have been denied.');
        } catch (AuthorizationException|ModelNotFoundException) {
            $this->addToAssertionCount(1);
        }
    }
}
