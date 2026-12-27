<?php

namespace Tests\Feature\Files;

use App\Enums\FilePurpose;
use App\Enums\PermissionKey;
use App\Filament\Admin\Resources\TenantResource\Pages\ListTenants;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Files\PrivateFiles;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\FakeR2;

class R2StorageTest extends AuthorizationTestCase
{
    public function test_switching_tenants_and_default_disks_preserves_isolation_and_original_bytes(): void
    {
        Storage::fake('private');
        $service = app(PrivateFiles::class);
        $first = TenantMembership::factory()->create();
        $this->activate($first);
        $this->roleFor($first, PermissionKey::CompanyManage);
        $logo = UploadedFile::fake()->image('logo.png');
        $local = $service->upload($first->user, FilePurpose::CompanyLogo, $logo);

        $r2 = new FakeR2;
        $remote = $service->upload($first->user, FilePurpose::CompanyLogo, $logo);
        $this->assertSame('r2', $remote->disk);
        $path = "/send-test-{$first->tenant_id}/{$remote->expectedKey()}";
        $this->assertSame($logo->get(), $r2->objects[$path]);
        $put = $r2->requests[0];
        $this->assertSame('https://'.str_repeat('a', 32).'.r2.cloudflarestorage.com'.$path, (string) $put->getUri());
        $this->assertFalse($put->hasHeader('x-amz-acl'));
        $this->assertTrue($put->hasHeader('Authorization'));
        $this->assertSame($logo->get(), $service->read($first->user, $local->identifier)[1]);

        $second = TenantMembership::factory()->create();
        $this->activate($second);
        $this->roleFor($second, PermissionKey::CompanyManage);
        $this->assertDenied(fn () => $service->read($second->user, $remote->identifier));
        $this->assertCount(2, $r2->requests);
        $other = $service->upload($second->user, FilePurpose::CompanyLogo, $logo);
        $this->assertArrayHasKey("/send-test-{$second->tenant_id}/{$other->expectedKey()}", $r2->objects);

        config(['filesystems.private_disk' => 'private']);
        $this->activate($first);
        $this->assertSame($logo->get(), $service->read($first->user, $remote->identifier)[1]);
        $r2->objects[$path] = str_repeat('x', $remote->size_bytes);
        try {
            $service->read($first->user, $remote->identifier);
            $this->fail('Corrupted object returned.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    public function test_missing_credentials_and_denied_writes_never_fall_back_to_local_storage(): void
    {
        Storage::fake('private');
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CompanyManage);
        $r2 = new FakeR2;
        $r2->denyWrites = true;
        foreach (['' => 'Configuração do armazenamento R2 inválida.', 'fake-secret' => 'Falha na gravação privada.'] as $secret => $message) {
            config(['filesystems.r2.client.secret' => $secret]);
            try {
                app(PrivateFiles::class)->upload($member->user, FilePurpose::CompanyLogo, UploadedFile::fake()->image('logo.png'));
                $this->fail('Upload succeeded unexpectedly.');
            } catch (RuntimeException $e) {
                $this->assertSame($message, $e->getMessage());
            }
            $this->assertDatabaseMissing('stored_files', ['tenant_id' => $member->tenant_id]);
            $this->assertSame([], Storage::disk('private')->allFiles());
        }
        $this->assertSame([], $r2->objects);
    }

    public function test_admin_sees_expected_bucket_without_secrets_only_when_enabled(): void
    {
        $tenant = TenantMembership::factory()->create()->tenant;
        $this->actingAs(User::factory()->platformAdmin()->create(), 'platform');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $table = fn () => Livewire::test(ListTenants::class)->call('loadTable')->searchTable($tenant->slug);
        $table()->assertDontSee('Bucket R2');
        $r2 = new FakeR2;
        $table()->assertSee("send-test-{$tenant->id}")->assertDontSee('fake-secret')->assertDontSee('fake-key');
        $this->assertSame([], $r2->requests);
    }
}
