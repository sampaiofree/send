<?php

namespace Tests\Feature\Documents;

use App\Actions\Documents\GenerateDemoPdf;
use App\Enums\FilePurpose;
use App\Enums\PermissionKey;
use App\Jobs\RenderDemoPdf;
use App\Models\StoredFile;
use App\Models\TenantMembership;
use App\Services\Documents\DemoDocument;
use App\Services\Documents\PdfRenderer;
use App\Services\Documents\PdfValidator;
use App\Services\Files\PrivateFiles;
use App\Services\Tenancy\TenantContext;
use FPDF;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Authorization\AuthorizationTestCase;

class PrivateDemoPdfTest extends AuthorizationTestCase
{
    private function samplePdf(): string
    {
        $pdf = new FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->Cell(0, 10, 'Fictitious test document');

        return $pdf->Output('S');
    }

    public function test_private_pdf_download_and_retry_are_tenant_scoped(): void
    {
        Storage::fake('private');
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::TemplatesManage);
        $bytes = $this->samplePdf();
        $this->mock(PdfRenderer::class)->shouldReceive('render')->once()->andReturn($bytes);
        $request = (string) Str::uuid();
        $document = new DemoDocument(1);
        $generate = app(GenerateDemoPdf::class);
        $file = $generate->execute($member->user, $request, $document);
        $same = $generate->execute($member->user, $request, $document);

        $this->assertSame($file->id, $same->id);
        $this->assertSame(hash('sha256', $bytes), $same->sha256);
        $this->assertSame(FilePurpose::DemoPdf, $same->purpose);
        $this->assertSame(strlen($bytes), $same->size_bytes);
        $this->assertCount(1, Storage::disk('private')->allFiles());
        $this->assertDatabaseHas('activity_logs', ['action' => 'file.generated', 'subject_id' => $file->id, 'tenant_id' => $member->tenant_id]);

        $url = route('private-files.download', ['tenant' => $member->tenant->slug, 'identifier' => $file->identifier]);
        $this->actingAs($member->user)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertContent($bytes);
        $this->actingAs($member->user)->postJson(route('private-files.upload', ['tenant' => $member->tenant->slug, 'purpose' => 'demo_pdf']), [
            'file' => UploadedFile::fake()->createWithContent('document.pdf', $bytes),
        ])->assertForbidden();

        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::TemplatesManage);
        $this->actingAs($other->user)->get($url)->assertForbidden();
        $this->get(route('private-files.download', ['tenant' => $other->tenant->slug, 'identifier' => $file->identifier]))->assertNotFound();
        $this->activate($other);
        $this->assertNull(app(PrivateFiles::class)->findDemoPdf($other->user, $request, $document->fingerprint()));

        $this->activate($member);
        Storage::disk('private')->put($file->storage_key, 'corrupt');
        $this->actingAs($member->user)->get($url)->assertStatus(409);
    }

    public function test_renderer_failure_creates_no_artifact_and_retry_can_succeed(): void
    {
        $filesBefore = DB::table('stored_files')->count();
        Storage::fake('private');
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::TemplatesManage);
        $renderer = $this->mock(PdfRenderer::class);
        $renderer->shouldReceive('render')->once()->andThrow(new \RuntimeException('render failure'));
        $renderer->shouldReceive('render')->once()->andReturn($this->samplePdf());
        $generate = app(GenerateDemoPdf::class);
        $request = (string) Str::uuid();
        $document = new DemoDocument(1);
        try {
            $generate->execute($member->user, $request, $document);
            $this->fail('Failure not propagated');
        } catch (\RuntimeException $failure) {
            $this->assertSame('render failure', $failure->getMessage());
        }
        $this->assertDatabaseCount('stored_files', $filesBefore);
        $this->assertSame([], Storage::disk('private')->allFiles());
        $file = $generate->execute($member->user, $request, $document);
        $this->assertSame('ready', $file->status);
    }

    public function test_storage_failure_does_not_create_metadata_and_invalid_pdf_is_denied(): void
    {
        $filesBefore = DB::table('stored_files')->count();
        Storage::fake('private');
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::TemplatesManage);
        $service = app(PrivateFiles::class);
        $request = (string) Str::uuid();
        $hash = (new DemoDocument(1))->fingerprint();
        try {
            $service->storeDemoPdf($member->user, $request, $hash, 'invalid');
            $this->fail('Invalid PDF accepted');
        } catch (ValidationException) {
            $this->assertDatabaseCount('stored_files', $filesBefore);
        }

        Storage::shouldReceive('disk')->with('private')->andReturn(new class
        {
            public function put(...$args): bool
            {
                return false;
            }

            public function delete(...$args): bool
            {
                return true;
            }
        });
        try {
            $service->storeDemoPdf($member->user, $request, $hash, $this->samplePdf());
            $this->fail('Storage write failure accepted');
        } catch (\RuntimeException $failure) {
            $this->assertSame('Falha na gravação privada.', $failure->getMessage());
        }
        $this->assertDatabaseCount('stored_files', $filesBefore);
    }

    public function test_unauthorized_generation_and_conflicting_retry_are_denied(): void
    {
        $filesBefore = DB::table('stored_files')->count();
        Storage::fake('private');
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $document = new DemoDocument(1);
        $request = (string) Str::uuid();
        $service = app(PrivateFiles::class);
        $this->assertDenied(fn () => $service->storeDemoPdf($member->user, $request, $document->fingerprint(), $this->samplePdf()));
        $this->roleFor($member, PermissionKey::TemplatesManage);
        $service->storeDemoPdf($member->user, $request, $document->fingerprint(), $this->samplePdf());
        try {
            $service->findDemoPdf($member->user, $request, (new DemoDocument(2))->fingerprint());
            $this->fail('Conflicting request accepted');
        } catch (HttpException $failure) {
            $this->assertSame(409, $failure->getStatusCode());
        }
        $this->assertDatabaseCount('stored_files', $filesBefore + 1);
    }

    public function test_pdf_metadata_failure_compensates_private_file(): void
    {
        $filesBefore = DB::table('stored_files')->count();
        Storage::fake('private');
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::TemplatesManage);
        StoredFile::creating(fn () => throw new \RuntimeException('PDF metadata failure'));
        try {
            app(PrivateFiles::class)->storeDemoPdf($member->user, (string) Str::uuid(), (new DemoDocument(1))->fingerprint(), $this->samplePdf());
            $this->fail('Metadata failure accepted');
        } catch (\RuntimeException $failure) {
            $this->assertSame('PDF metadata failure', $failure->getMessage());
        }
        $this->assertDatabaseCount('stored_files', $filesBefore);
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_mysql_unique_request_and_purpose_constraint(): void
    {
        Storage::fake('private');
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::TemplatesManage);
        $document = new DemoDocument(1);
        $file = app(PrivateFiles::class)->storeDemoPdf($member->user, (string) Str::uuid(), $document->fingerprint(), $this->samplePdf());
        try {
            DB::table('stored_files')->where('id', $file->id)->update(['document_request_hash' => null]);
            $this->fail('Incomplete request accepted');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        $record = DB::table('stored_files')->where('id', $file->id)->first();
        $duplicate = (array) $record;
        unset($duplicate['id']);
        $duplicate['identifier'] = (string) Str::uuid();
        $duplicate['storage_key'] = 'tenants/'.$member->tenant_id.'/'.$duplicate['identifier'];
        $this->expectException(QueryException::class);
        DB::table('stored_files')->insert($duplicate);
    }

    public function test_real_redis_workers_render_two_tenants_and_retry_without_duplicate(): void
    {
        if (! env('PDF_TEST_REDIS', false)) {
            $this->markTestSkipped('Set PDF_TEST_REDIS=true with a dedicated Redis test service.');
        }

        config(['database.redis.default.port' => (int) env('PDF_TEST_REDIS_PORT', 6380)]);
        $filesBefore = DB::table('stored_files')->count();
        Storage::fake('private');
        $first = TenantMembership::factory()->create();
        $second = TenantMembership::factory()->create();
        foreach ([$first, $second] as $member) {
            $this->activate($member);
            $this->roleFor($member, PermissionKey::TemplatesManage);
        }
        $context = app(TenantContext::class);
        $context->clear();

        $queue = 'dev008-test-'.Str::uuid();
        $connection = Queue::connection('redis');
        $jobs = [
            new RenderDemoPdf($first->tenant_id, $first->user_id, new DemoDocument(1)),
            new RenderDemoPdf($second->tenant_id, $second->user_id, new DemoDocument(2)),
        ];

        DB::transaction(function () use ($jobs, $connection, $queue) {
            foreach ([$jobs[0], $jobs[1], $jobs[0]] as $job) {
                $connection->push($job, '', $queue);
            }
            $this->assertSame(0, $connection->size($queue));
        });
        $this->assertSame(3, $connection->size($queue));

        $worker = app('queue.worker');
        $options = new WorkerOptions(timeout: 75, sleep: 0, maxTries: 1);
        for ($i = 0; $i < 3; $i++) {
            $start = hrtime(true);
            $worker->runNextJob('redis', $queue, $options);
            fwrite(STDERR, sprintf("\nRedis job %d: %.2f s; PHP peak %.2f MiB\n", $i + 1, (hrtime(true) - $start) / 1e9, memory_get_peak_usage(true) / 1048576));
            $this->assertDenied(fn () => $context->tenantId());
        }

        $this->assertSame(0, $connection->size($queue));
        $this->assertDatabaseCount('stored_files', $filesBefore + 2);
        foreach ([$first, $second] as $index => $member) {
            $this->activate($member);
            $file = StoredFile::query()->sole();
            $this->assertSame($jobs[$index]->requestId, $file->document_request_id);
            [, $bytes] = app(PrivateFiles::class)->read($member->user, $file->identifier);
            $this->assertSame($file->sha256, hash('sha256', $bytes));
            $pages = app(PdfValidator::class)->inspect($bytes)->getPageCount();
            $this->assertTrue($index === 0 ? $pages === 1 : $pages > 1);
        }
        $this->assertDatabaseCount('stored_files', $filesBefore + 2);
        $this->assertCount(2, Storage::disk('private')->allFiles());
    }
}
