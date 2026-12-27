<?php

namespace Tests\Feature\Files;

use App\Actions\Authorization\ManageTechnicalAuthorization;
use App\Enums\FilePurpose;
use App\Enums\PermissionKey;
use App\Enums\TechnicalClassification;
use App\Filament\Pages\CompanySettings;
use App\Filament\Support\CompanyLogoPreview;
use App\Models\Service;
use App\Models\StoredFile;
use App\Models\TenantMembership;
use App\Models\TenantSetting;
use App\Services\Files\PrivateFiles;
use DOMDocument;
use DOMXPath;
use Filament\Facades\Filament;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;

class PrivateFilesTest extends AuthorizationTestCase
{
    public function test_authorized_upload_and_download_and_tampering(): void
    {
        Storage::fake('private');
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CompanyManage);
        $upload = UploadedFile::fake()->image('logo.png');
        $bytes = $upload->get();
        $this->actingAs($member->user)->postJson(route('private-files.upload', ['tenant' => $member->tenant->slug, 'purpose' => 'company_logo']), ['file' => $upload, 'tenant_id' => 999, 'storage_key' => '../secret'])->assertCreated();
        $this->activate($member);
        $file = TenantSetting::query()->firstOrFail()->logo;
        $this->assertSame(hash('sha256', $bytes), $file->sha256);
        $this->assertSame(strlen($bytes), $file->size_bytes);
        $this->assertSame($file->expectedKey(), $file->storage_key);
        $url = route('private-files.download', ['tenant' => $member->tenant->slug, 'identifier' => $file->identifier]);
        $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertContent($bytes);
        $this->get('/private-files/'.$member->tenant->slug.'/invalid')->assertNotFound();
        Storage::disk('private')->put($file->storage_key, 'corrupt');
        $this->get($url)->assertStatus(409);
        DB::table('stored_files')->where('id', $file->id)->update(['storage_key' => '../secret']);
        $this->get($url)->assertNotFound();

        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::CompanyManage);
        $this->actingAs($other->user)->get($url)->assertForbidden();
        $this->get(route('private-files.download', ['tenant' => $other->tenant->slug, 'identifier' => $file->identifier]))->assertNotFound();
    }

    public function test_logo_upload_from_company_settings_action(): void
    {
        Storage::fake('private');
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CompanyManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        Livewire::test(CompanySettings::class)
            ->assertSee('Adicionar logotipo')->assertDontSee('Baixar logotipo')
            ->set('data.trade_name', 'Edição pendente')
            ->callAction('logo', data: ['file' => UploadedFile::fake()->image('logo.png', 600, 240)])
            ->assertHasNoActionErrors()->assertDispatched('company-logo-updated')
            ->assertSee('Alterar logotipo')->assertSee('Baixar logotipo')->assertSee('data:image/png;base64,')
            ->assertSet('data.trade_name', 'Edição pendente');
        $this->assertDatabaseHas('stored_files', ['tenant_id' => $member->tenant_id, 'purpose' => 'company_logo']);
        $original = TenantSetting::sole()->logo;
        $this->assertNotSame('Edição pendente', $member->tenant->refresh()->trade_name);
        Livewire::test(CompanySettings::class)
            ->callAction('logo', data: ['file' => UploadedFile::fake()->image('large.jpg')->size(2049)])
            ->assertHasActionErrors(['file']);
        $this->assertTrue($original->is(TenantSetting::sole()->logo));
        Livewire::test(CompanySettings::class)
            ->callAction('logo', data: ['file' => UploadedFile::fake()->image('new.jpg', 120, 300)])
            ->assertHasNoActionErrors()->assertSee(TenantSetting::sole()->logo->identifier)
            ->assertDontSee($original->identifier);
        Storage::disk('private')->assertExists($original->storage_key);
        Storage::disk('private')->put(TenantSetting::sole()->logo->storage_key, 'corrupt');
        Livewire::test(CompanySettings::class)
            ->assertSee('Não foi possível exibir o logotipo')
            ->assertSee('Alterar logotipo')->assertDontSee('Baixar logotipo');
    }

    public function test_only_the_active_company_thumbnail_is_shown_without_granting_file_access(): void
    {
        Storage::fake('private');
        $manager = TenantMembership::factory()->create();
        $this->activate($manager);
        $this->roleFor($manager, PermissionKey::CompanyManage);
        $logo = app(PrivateFiles::class)->upload($manager->user, FilePurpose::CompanyLogo, UploadedFile::fake()->image('logo.png', 600, 240));
        Cache::put("tenants:{$logo->tenant_id}:logo:{$logo->identifier}:{$logo->sha256}", 'old-thumbnail', 3600);
        $preview = CompanyLogoPreview::image($logo, compact: true);
        $this->assertNotNull($preview);
        $this->assertNotSame('old-thumbnail', $preview);
        $this->assertSame([330, 132], array_slice(getimagesizefromstring(base64_decode(explode(',', $preview)[1])), 0, 2));

        $reader = TenantMembership::factory()->for($manager->tenant)->create();
        $other = TenantMembership::factory()->for($reader->user)->create();
        $url = '/app/'.$manager->tenant->slug;
        $page = $this->actingAs($reader->user)->get($url)->assertOk()->assertDontSee($logo->storage_key);
        $document = new DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new DOMXPath($document);
        foreach (['send-active-context', 'fi-tenant-menu-trigger'] as $container) {
            $images = $xpath->query("//*[contains(@class, '$container')]//img");
            $this->assertGreaterThan(0, $images->length, $container);
            foreach ($images as $image) {
                $this->assertSame($preview, $image->getAttribute('src'));
            }
        }
        $this->get($url.'/settings/company')->assertForbidden();
        $this->postJson(route('private-files.upload', ['tenant' => $manager->tenant->slug, 'purpose' => 'company_logo']),
            ['file' => UploadedFile::fake()->image('unauthorized.png')])->assertForbidden();
        $this->get(route('private-files.download', ['tenant' => $manager->tenant->slug, 'identifier' => $logo->identifier]))->assertForbidden();
        $this->get('/app/'.$other->tenant->slug)->assertOk()->assertDontSee($preview, false);
        $this->activate($other);
        $this->assertNull(CompanyLogoPreview::image($logo, compact: true));
    }

    public function test_navigation_preview_preserves_transparency_and_does_not_enlarge_small_logos(): void
    {
        Storage::fake('private');
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CompanyManage);
        foreach ([[1008, 240, 336, 80], [64, 32, 64, 32]] as [$width, $height, $expectedWidth, $expectedHeight]) {
            $source = imagecreatetruecolor($width, $height);
            imagealphablending($source, false);
            imagesavealpha($source, true);
            imagefill($source, 0, 0, imagecolorallocatealpha($source, 0, 0, 0, 127));
            imagefilledrectangle($source, 0, 0, intdiv($width, 2), $height - 1, imagecolorallocate($source, 10, 20, 30));
            ob_start();
            imagepng($source);
            $bytes = ob_get_clean();
            $logo = app(PrivateFiles::class)->upload($member->user, FilePurpose::CompanyLogo, UploadedFile::fake()->createWithContent('logo.png', $bytes));
            $preview = CompanyLogoPreview::image($logo, compact: true);
            $image = imagecreatefromstring(base64_decode(explode(',', $preview)[1]));
            $this->assertSame([$expectedWidth, $expectedHeight], [imagesx($image), imagesy($image)]);
            $this->assertSame(0, imagecolorat($image, 0, 0) >> 24);
            $this->assertSame(127, imagecolorat($image, $expectedWidth - 1, 0) >> 24);
            $this->assertSame($bytes, Storage::disk('private')->get($logo->storage_key));
        }
    }

    public function test_invalid_uploads_and_storage_failure_leave_no_records(): void
    {
        $filesBefore = DB::table('stored_files')->count();
        Storage::fake('private');
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CompanyManage);
        $service = app(PrivateFiles::class);
        foreach ([UploadedFile::fake()->create('fake.png', 1, 'image/png'), UploadedFile::fake()->image('bad.jpg')->size(2049), UploadedFile::fake()->image('bad.svg')] as $upload) {
            try {
                $service->upload($member->user, FilePurpose::CompanyLogo, $upload);
                $this->fail('Invalid upload accepted');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertDatabaseCount('stored_files', $filesBefore);
        $failed = \Mockery::mock(Filesystem::class);
        $failed->shouldReceive('put')->once()->andReturn(false);
        $failed->shouldReceive('delete')->once()->andReturn(true);
        Storage::shouldReceive('disk')->with('private')->andReturn($failed);
        try {
            $service->upload($member->user, FilePurpose::CompanyLogo, UploadedFile::fake()->image('logo.png'));
            $this->fail('Storage failure accepted');
        } catch (\RuntimeException $failure) {
            $this->assertSame('Falha na gravação privada.', $failure->getMessage());
        }
        $this->assertDatabaseCount('stored_files', $filesBefore);
        $this->assertDatabaseMissing('tenant_settings', ['tenant_id' => $member->tenant_id]);
    }

    public function test_database_failure_compensates_storage_write(): void
    {
        $filesBefore = DB::table('stored_files')->count();
        Storage::fake('private');
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CompanyManage);
        StoredFile::creating(fn () => throw new \RuntimeException('metadata failure'));
        try {
            app(PrivateFiles::class)->upload($member->user, FilePurpose::CompanyLogo, UploadedFile::fake()->image('logo.png'));
            $this->fail('Metadata failure was swallowed.');
        } catch (\RuntimeException $failure) {
            $this->assertSame('metadata failure', $failure->getMessage());
        }
        $this->assertSame([], Storage::disk('private')->allFiles());
        $this->assertDatabaseCount('stored_files', $filesBefore);
        $this->assertDatabaseMissing('tenant_settings', ['tenant_id' => $member->tenant_id]);
    }

    public function test_nonexistent_customer_and_cross_tenant_evidence_are_rejected_by_mysql(): void
    {
        Storage::fake('private');
        $owner = TenantMembership::factory()->withServiceApproval()->create();
        $this->activate($owner);
        $this->roleFor($owner, PermissionKey::TechnicalAuthorizationsManage);
        $file = app(PrivateFiles::class)->upload($owner->user, FilePurpose::TechnicalEvidence, UploadedFile::fake()->image('evidence.png'));
        try {
            DB::table('stored_files')->where('id', $file->id)->update(['customer_id' => 100]);
            $this->fail('Nonexistent customer association accepted.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        $other = TenantMembership::factory()->withServiceApproval()->create();
        $target = TenantMembership::factory()->for($other->tenant)->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::TechnicalAuthorizationsManage);
        $service = Service::factory()->create();
        $this->assertDenied(fn () => app(ManageTechnicalAuthorization::class)->grant($other->user, $target, $service, TechnicalClassification::Accredited, '2026-12-01', evidenceIdentifier: $file->identifier));
        $grant = app(ManageTechnicalAuthorization::class)->grant($other->user, $target, $service, TechnicalClassification::Accredited, '2026-12-01');
        $this->expectException(QueryException::class);
        DB::table('technical_authorizations')->where('id', $grant->id)->update(['evidence_file_id' => $file->id]);
    }

    public function test_evidence_is_purpose_scoped_and_composite_foreign_keys_are_enforced(): void
    {
        Storage::fake('private');
        $member = TenantMembership::factory()->withServiceApproval()->create();
        $target = TenantMembership::factory()->for($member->tenant)->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::TechnicalAuthorizationsManage);
        $service = Service::factory()->create();
        $file = app(PrivateFiles::class)->upload($member->user, FilePurpose::TechnicalEvidence, UploadedFile::fake()->image('evidence.png'));
        $grant = app(ManageTechnicalAuthorization::class)->grant($member->user, $target, $service, TechnicalClassification::Accredited, '2026-12-01', evidenceIdentifier: $file->identifier);
        $this->assertSame($file->id, $grant->evidence_file_id);
        $this->assertDatabaseHas('activity_logs', ['action' => 'technical_authorization.granted', 'subject_id' => $grant->id]);
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->assertDenied(fn () => app(PrivateFiles::class)->upload($other->user, FilePurpose::CompanyLogo, UploadedFile::fake()->image('logo.png')));
        $this->expectException(QueryException::class);
        DB::table('tenant_settings')->insert(['tenant_id' => $other->tenant_id, 'logo_file_id' => $file->id]);
    }
}
