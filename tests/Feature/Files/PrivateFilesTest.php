<?php

namespace Tests\Feature\Files;

use App\Actions\Authorization\ManageTechnicalAuthorization;
use App\Enums\FilePurpose;
use App\Enums\PermissionKey;
use App\Enums\TechnicalClassification;
use App\Filament\Pages\CompanySettings;
use App\Models\Service;
use App\Models\StoredFile;
use App\Models\TenantMembership;
use App\Models\TenantSetting;
use App\Services\Files\PrivateFiles;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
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
            ->callAction('logo', data: ['file' => UploadedFile::fake()->image('logo.png')])
            ->assertHasNoActionErrors();
        $this->assertDatabaseHas('stored_files', ['tenant_id' => $member->tenant_id, 'purpose' => 'company_logo']);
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
        Storage::shouldReceive('disk')->with('private')->andReturn(new class
        {
            public function put(...$args)
            {
                return false;
            }

            public function delete(...$args)
            {
                return true;
            }
        });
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
        $owner = TenantMembership::factory()->create();
        $this->activate($owner);
        $this->roleFor($owner, PermissionKey::TechnicalAuthorizationsManage);
        $file = app(PrivateFiles::class)->upload($owner->user, FilePurpose::TechnicalEvidence, UploadedFile::fake()->image('evidence.png'));
        try {
            DB::table('stored_files')->where('id', $file->id)->update(['customer_id' => 100]);
            $this->fail('Nonexistent customer association accepted.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        $other = TenantMembership::factory()->create();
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
        $member = TenantMembership::factory()->create();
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
