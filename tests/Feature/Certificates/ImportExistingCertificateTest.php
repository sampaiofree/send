<?php

namespace Tests\Feature\Certificates;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Certificates\ArchiveQr;
use App\Actions\Certificates\ArchiveRegistration;
use App\Actions\Certificates\ImportExistingCertificate;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Actions\Registrations\RegisterFormOption;
use App\Enums\DocumentType;
use App\Enums\PermissionKey;
use App\Models\ArchiveQrReservation;
use App\Models\Certificate;
use App\Models\Customer;
use App\Models\DocumentNumber;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use App\Services\Numbering\NumberingDefaults;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\AssetFixture;
use Zxing\QrReader;

class ImportExistingCertificateTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private Customer $customer;

    private ImportExistingCertificate $action;

    private string $bytes;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $admin = TenantMembership::factory()->create();
        $this->activate($admin);
        $this->roleFor($admin, PermissionKey::NumberingManage, PermissionKey::CustomersManage);
        app(ConfigureDocumentNumbering::class)->execute($admin->user, DocumentType::Certificate, ['default' => NumberingDefaults::format(DocumentType::Certificate)]);
        $this->customer = app(ManageCustomers::class)->save($admin->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente de testes']);
        $this->member = TenantMembership::factory()->for($admin->tenant)->create();
        $this->activate($this->member);
        $this->roleFor($this->member, PermissionKey::CertificatesImportExisting);
        $this->action = app(ImportExistingCertificate::class);
        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, 'Arquivo de teste');
        // Synthetic signature marker only. It must survive intact.
        $this->bytes = str_replace('%%EOF', "% /ByteRange /Sig\n%%EOF", $pdf->Output('S'));
    }

    private function data(array $overrides = []): array
    {
        return $overrides + ['customer_id' => $this->customer->id, 'revision' => '02', 'number' => 'CAL-0045/2025',
            'classification' => 'non_accredited', 'issue_date' => '2025-02-04',
            'pdf' => UploadedFile::fake()->createWithContent('original.pdf', $this->bytes)];
    }

    public function test_unavailable_modern_reader_leaves_the_current_original_and_qr_untouched_until_retry(): void
    {
        $actor = $this->member->user;
        $reader = config('documents.qpdf_path');
        config(['documents.qpdf_path' => '/nonexistent/send-qpdf']);
        $original = $this->action->execute($actor, $this->data());
        $reservation = app(ArchiveQr::class)->reserve($actor);
        $bytes = file_get_contents(base_path('tests/Fixtures/documents/archive-compressed.pdf'));
        $retry = fn () => $this->action->execute($actor, $this->data([
            'qr_reservation_id' => $reservation->id,
            'expected_revision_id' => $original->id,
            'revision' => '03',
            'pdf' => UploadedFile::fake()->createWithContent('acervo.pdf', $bytes),
        ]));

        try {
            $retry();
            $this->fail('Modern PDF accepted without the reader.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('indisponível', $error->errors()['pdf'][0]);
            $this->assertStringNotContainsString('send-qpdf', $error->getMessage());
        }
        $this->assertNull($reservation->refresh()->certificate_revision_id);
        $this->assertSame($original->id, $original->certificate->current_published_revision_id);
        $this->assertCount(1, Storage::disk('private')->allFiles());
        config(['documents.qpdf_path' => $reader]);
        $revision = $retry();
        $this->assertSame($revision->id, $reservation->refresh()->certificate_revision_id);
        $this->assertSame($bytes, Storage::disk('private')->get($revision->finalPdf->storage_key));
        $this->assertSame(hash('sha256', $bytes), $revision->pdf_sha256);
        $this->assertSame($this->bytes, Storage::disk('private')->get($original->finalPdf->storage_key));
        $this->assertSame('superseded', $original->refresh()->status);
        $this->assertCount(2, Storage::disk('private')->allFiles());
        $this->assertSame(1, DocumentNumber::query()->count());
    }

    public function test_external_pdf_with_reserved_image_keeps_its_bytes_and_public_archive_identity(): void
    {
        $actor = $this->member->user;
        $tenant = $this->member->tenant;
        $tenant->update(['legal_name' => 'Laboratório do acervo']);
        $this->activate($this->member);
        $reservation = app(ArchiveQr::class)->reserve($actor);
        $url = $reservation->verification_url;
        $unknown = $this->get(route('certificates.public-verification', ['token' => 'a-'.Str::uuid()]))->assertNotFound();
        $this->assertSame($unknown->getContent(), $this->get($url)->assertNotFound()->getContent());

        $download = route('certificates.archive-qr', ['tenant' => $tenant->slug, 'reservation' => $reservation->id]);
        $image = $this->actingAs($actor)->get($download)->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();
        $this->assertSame($url, (new QrReader($image, QrReader::SOURCE_TYPE_BLOB, false))->text(['TRY_HARDER' => true]));
        $this->assertSame($image, $this->get($download)->assertOk()->getContent());
        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(100, 10, 'CAL-0045/2025 REV 0002');
        $pdf->Image('data://image/png;base64,'.base64_encode($image), 10, 30, 32, 32, 'PNG');
        $bytes = $pdf->Output('S');
        $this->activate($this->member);
        $revision = $this->action->execute($actor, $this->data([
            'qr_reservation_id' => $reservation->id,
            'revision' => '0002',
            'pdf' => UploadedFile::fake()->createWithContent('com-qr.pdf', $bytes),
        ]));
        $this->assertSame($bytes, Storage::disk('private')->get($revision->finalPdf->storage_key));
        $this->assertSame(hash('sha256', $bytes), $revision->pdf_sha256);
        $this->assertSame($image, $this->get($download)->assertOk()->getContent());
        $tenant->update(['legal_name' => 'Novo nome do laboratório']);
        $this->app['auth']->forgetGuards();
        $page = $this->get($url)->assertOk()->assertSee('Certificado vigente no acervo')
            ->assertSee('Laboratório do acervo')->assertDontSee('Novo nome do laboratório')
            ->assertSee('CAL-0045/2025')->assertSee('0002')->assertSee('04/02/2025')
            ->assertSee('não atesta a validade técnica')->assertDontSee('Documento sem validade técnica.')
            ->assertDontSee('Cliente de testes')->assertDontSee('com-qr.pdf')->assertDontSee($revision->pdf_sha256)
            ->assertDontSee($download)->assertHeaderMissing('Set-Cookie')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $tenant->update(['status' => 'inactive']);
        $this->assertSame($unknown->getContent(), $this->get($url)->assertNotFound()->getContent());
    }

    public function test_revision_order_original_bytes_and_duplicate_rejection(): void
    {
        $actor = $this->member->user;
        $first = $this->action->execute($actor, $this->data());
        $certificate = $first->certificate;
        $this->assertNull($certificate->execution_item_id);
        $this->assertNull($first->public_token);
        $this->assertSame('02', $first->original_revision);
        $this->assertSame(hash('sha256', $this->bytes), $first->pdf_sha256);
        $this->assertSame($this->bytes, Storage::disk('private')->get($first->finalPdf->storage_key));
        $this->assertFalse(WorkOrder::query()->exists());
        $old = $this->action->execute($actor, $this->data(['revision' => '01', 'expected_revision_id' => $first->id]));
        $this->assertSame('superseded', $old->status);
        $this->assertSame($first->id, $certificate->refresh()->current_published_revision_id);
        $new = $this->action->execute($actor, $this->data(['revision' => '03', 'expected_revision_id' => $first->id]));
        $this->assertSame($new->id, $certificate->refresh()->current_published_revision_id);
        $this->assertSame('superseded', $first->refresh()->status);
        $this->assertSame(1, DocumentNumber::query()->count());
        try {
            $this->action->execute($actor, $this->data(['revision' => '3', 'expected_revision_id' => $new->id]));
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('revision', $e->errors());
        }
        $this->assertCount(3, Storage::disk('private')->allFiles());
        $this->assertSame(3, $certificate->revisions()->count());
    }

    public function test_next_calibration_is_an_optional_date_from_each_original_and_not_an_intervention(): void
    {
        $actor = $this->member->user;
        foreach (['2025-02-29', '31/12/2025', '0999-01-01'] as $invalid) {
            try {
                $this->action->execute($actor, $this->data(['next_due_date' => $invalid]));
                $this->fail('Invalid calibration date.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('next_due_date', $error->errors());
            }
        }
        $this->assertFalse(DocumentNumber::query()->exists());
        $first = $this->action->execute($actor, $this->data(['next_due_date' => '2024-02-29']));
        $latest = $this->action->execute($actor, $this->data(['revision' => '03', 'expected_revision_id' => $first->id, 'next_due_date' => '2029-09-30']));
        $old = $this->action->execute($actor, $this->data(['revision' => '01', 'expected_revision_id' => $latest->id]));
        $this->assertSame('2024-02-29', $first->refresh()->archive_next_due_date->toDateString());
        $this->assertSame('2029-09-30', $latest->refresh()->archive_next_due_date->toDateString());
        $this->assertNull($old->archive_next_due_date);
        $this->assertNull($latest->next_due_date);
        $this->assertNull($latest->execution_item_id);
        $this->assertDatabaseMissing('service_due_records', ['tenant_id' => $this->member->tenant_id]);
    }

    public function test_location_registration_requires_both_permissions_and_the_original_location_survives_later_edits(): void
    {
        $actor = $this->member->user;
        $register = app(RegisterFormOption::class);
        $context = new ArchiveRegistration($this->customer->id);
        $fields = ['name' => 'Unidade Norte', 'type_name' => 'Filial'];
        $this->assertDenied(fn () => $register->location($actor, $context, $this->customer->id, $fields));
        $this->roleFor($this->member, PermissionKey::CustomersManage);
        $location = $register->location($actor, $context, $this->customer->id, $fields);
        $original = $this->action->execute($actor, $this->data(['customer_location_id' => $location->id]));
        $this->assertTrue($original->certificate->location->is($location));
        $this->assertSame('Unidade Norte', $original->customer_snapshot['location']['name']);
        $this->assertSame($this->bytes, Storage::disk('private')->get($original->finalPdf->storage_key));
        $customers = app(ManageCustomers::class);
        $customers->saveLocation($actor, $this->customer, $location, ['name' => 'Novo nome'] + $fields);
        $customers->changeStatus($actor, $this->customer, false, $location);
        $latest = $this->action->execute($actor, $this->data(['revision' => '03', 'expected_revision_id' => $original->id]));
        $this->assertSame($original->customer_snapshot['location'], $latest->customer_snapshot['location']);
        $this->assertSame($location->id, $latest->certificate->customer_location_id);
        $manager = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($manager, PermissionKey::CustomersManage);
        $this->activate($manager);
        $this->assertDenied(fn () => $register->location($manager->user, $context, $this->customer->id, $fields));
    }

    public function test_location_must_be_active_and_belong_to_the_customer_and_tenant(): void
    {
        $customers = app(ManageCustomers::class);
        $fields = ['name' => 'Base Norte', 'type_name' => 'Filial'];
        $outside = TenantMembership::factory()->create();
        $this->activate($outside);
        $this->roleFor($outside, PermissionKey::CustomersManage);
        $client = $customers->save($outside->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente externo']);
        $foreign = $customers->saveLocation($outside->user, $client, null, $fields);
        $this->activate($this->member);
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::CustomersManage);
        $other = $customers->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente']);
        $unrelated = $customers->saveLocation($actor, $other, null, $fields);
        $inactive = $customers->saveLocation($actor, $this->customer, null, $fields);
        $customers->changeStatus($actor, $this->customer, false, $inactive);
        foreach ([$unrelated, $inactive, $foreign] as $invalid) {
            try {
                $this->action->execute($actor, $this->data(['customer_location_id' => $invalid->id]));
                $this->fail('Invalid location accepted.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('customer_location_id', $error->errors());
            }
        }
        $this->assertFalse(Certificate::query()->exists());
        $this->assertEmpty(Storage::disk('private')->allFiles());
        $location = $customers->saveLocation($actor, $this->customer, null, ['name' => 'Base Sul'] + $fields);
        $original = $this->action->execute($actor, $this->data());
        try {
            $this->action->execute($actor, $this->data(['customer_location_id' => $location->id, 'revision' => '03', 'expected_revision_id' => $original->id]));
            $this->fail('Location changed through a revision.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('number', $error->errors());
        }
        $this->assertNull($original->certificate->customer_location_id);
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('cert_archive_location_fk');
        DB::table('certificates')->where('tenant_id', $this->member->tenant_id)->where('id', $original->certificate_id)
            ->update(['customer_location_id' => $unrelated->id]);
    }

    public function test_archive_asset_registration_requires_both_permissions_and_respects_the_fixed_customer(): void
    {
        $register = app(RegisterFormOption::class);
        $context = new ArchiveRegistration($this->customer->id);
        $actor = $this->member->user;
        $this->assertDenied(fn () => $register->asset($actor, $context, $this->customer->id, null, []));
        $this->roleFor($this->member, PermissionKey::AssetsManage, PermissionKey::AssetTypesManage, PermissionKey::CustomersManage);
        $other = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Outro teste']);
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Medidor', 'active' => true, 'fields' => []]);
        $data = ['customer_id' => $other->id, 'asset_type_id' => $type->id, 'tag' => 'EQ-01'];
        $this->assertDenied(fn () => $register->asset($actor, $context, $other->id, null, $data));
        $asset = $register->asset($actor, $context, $this->customer->id, null, $data);
        $this->assertDatabaseMissing('service_case_assets', ['asset_id' => $asset->id]);
        $this->assertDatabaseMissing('service_cases', ['tenant_id' => $this->member->tenant_id]);
        $this->assertSame($this->customer->id, $asset->customer_id);
        $member = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($member, PermissionKey::AssetsManage);
        $this->activate($member);
        $this->assertDenied(fn () => $register->asset($member->user, new ArchiveRegistration, $this->customer->id, null, $data));
    }

    public function test_rejects_invalid_pdf_and_retains_current_revision(): void
    {
        $actor = $this->member->user;
        $first = $this->action->execute($actor, $this->data());
        foreach (['invalid', str_replace('%%EOF', "% /JavaScript\n%%EOF", $this->bytes)] as $bytes) {
            try {
                $this->action->execute($actor, $this->data(['revision' => '03', 'expected_revision_id' => $first->id, 'pdf' => UploadedFile::fake()->createWithContent('malformado.pdf', $bytes)]));
                $this->fail();
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('pdf', $e->errors());
            }
        }
        $this->assertSame('published', $first->refresh()->status);
        $this->assertCount(1, Storage::disk('private')->allFiles());
    }

    public function test_only_an_asset_of_the_same_customer_can_be_linked(): void
    {
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::AssetsManage, PermissionKey::AssetTypesManage, PermissionKey::CustomersManage);
        $other = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Outro teste']);
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Medidor', 'active' => true, 'fields' => [['label' => 'Faixa', 'type' => 'decimal', 'required' => false]]]);
        $first = $this->action->execute($actor, $this->data());
        foreach ([$other, $this->customer] as $customer) {
            $asset = AssetFixture::existing(['customer_id' => $customer->id, 'asset_type_id' => $type->id, 'status' => 'active', 'tag' => 'MAN-'.$customer->id]);
            try {
                $this->action->linkAsset($actor, $first->certificate, $asset->id);
                $this->assertSame($customer->id, $this->customer->id);
            } catch (ValidationException $e) {
                $this->assertSame($customer->id, $other->id);
                $this->assertArrayHasKey('asset_id', $e->errors());
            }
        }
        $this->assertSame($asset->id, $first->certificate->refresh()->asset_id);
        $this->assertSame(1, $first->certificate->revisions()->count());
    }

    public function test_other_customer_cannot_receive_the_same_archive_pdf_or_number(): void
    {
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::CustomersManage);
        $other = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Segundo cliente']);
        $first = $this->action->execute($actor, $this->data());
        $this->assertFalse($actor->can('viewAny', Certificate::class));
        $this->assertTrue($actor->can('view', $first->certificate));
        $this->assertFalse($actor->can('publish', $first->certificate));
        foreach (['pdf' => ['number' => 'CAL-0046/2025'], 'number' => ['pdf' => UploadedFile::fake()->createWithContent('outro.pdf', $this->bytes."\n")]] as $field => $data) {
            try {
                $this->action->execute($actor, $this->data($data + ['customer_id' => $other->id]));
                $this->fail();
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors());
                $this->assertStringNotContainsString($this->customer->legal_name, $e->getMessage());
            }
        }
        $this->assertCount(1, Storage::disk('private')->allFiles());
        $this->assertSame(1, DocumentNumber::query()->count());
    }

    public function test_failed_storage_write_cannot_supersede_original(): void
    {
        $actor = $this->member->user;
        $first = $this->action->execute($actor, $this->data());
        $disk = Storage::disk('private');
        $failed = \Mockery::mock(FilesystemAdapter::class);
        $failed->shouldReceive('put')->once()->andReturn(false);
        $failed->shouldReceive('delete')->once()->andReturn(true);
        Storage::set('private', $failed);
        try {
            $this->action->execute($actor, $this->data(['revision' => '03', 'expected_revision_id' => $first->id]));
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertSame('Falha na gravação privada.', $e->getMessage());
        } finally {
            Storage::set('private', $disk);
        }
        $this->assertSame('published', $first->refresh()->status);
        $this->assertSame($first->id, $first->certificate->current_published_revision_id);
        $this->assertSame(1, $first->certificate->revisions()->count());
    }

    public function test_draft_permission_does_not_permit_import(): void
    {
        $member = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CertificatesDraft);
        $this->expectException(AuthorizationException::class);
        $this->action->execute($member->user, $this->data());
    }

    public function test_reservation_is_private_to_its_author_in_the_correct_tenant_until_consumed(): void
    {
        $qr = app(ArchiveQr::class);
        $reservation = $qr->reserve($this->member->user);
        $download = fn ($tenant) => route('certificates.archive-qr', ['tenant' => $tenant->slug, 'reservation' => $reservation->id]);
        $other = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($other);
        $this->assertDenied(fn () => $qr->reserve($other->user));
        $this->roleFor($other, PermissionKey::CertificatesImportExisting);
        $qr->cancel($other->user, $reservation->id);
        $this->assertReservationRejected($reservation, $other);
        $this->actingAs($other->user)->get($download($other->tenant))->assertNotFound();

        $outside = TenantMembership::factory()->create();
        $this->activate($outside);
        $this->roleFor($outside, PermissionKey::CertificatesImportExisting);
        $foreign = $qr->reserve($outside->user);
        $this->actingAs($outside->user)->get($download($outside->tenant))->assertNotFound();
        $this->activate($this->member);
        $this->assertReservationRejected($foreign, $this->member);

        $this->action->execute($this->member->user, $this->data(['qr_reservation_id' => $reservation->id]));
        $this->actingAs($other->user)->get($download($other->tenant))->assertOk();
        $this->actingAs($outside->user)->get($download($outside->tenant))->assertNotFound();
        $unauthorized = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->actingAs($unauthorized->user)->get($download($this->member->tenant))->assertForbidden();
    }

    public function test_cancelled_or_expired_urls_cannot_be_used_for_import(): void
    {
        $qr = app(ArchiveQr::class);
        $actor = $this->member->user;
        $cancelled = $qr->reserve($actor);
        $qr->cancel($actor, $cancelled->id);
        $qr->cancel($actor, $cancelled->id);
        $this->assertReservationRejected($cancelled, $this->member);
        $expired = $qr->reserve($actor);
        $this->assertNotSame($expired->verification_url, $cancelled->verification_url);
        $this->travel(24)->hours();
        $this->assertReservationRejected($expired, $this->member);
        $this->assertFalse(DocumentNumber::query()->exists());
        $this->assertFalse(Certificate::query()->exists());
        $this->assertEmpty(Storage::disk('private')->allFiles());
        $this->actingAs($actor)->get(route('certificates.archive-qr', ['tenant' => $this->member->tenant->slug, 'reservation' => $expired->id]))->assertNotFound();
        $this->activate($this->member);
        $qr->reserve($actor);
        $this->assertFalse(ArchiveQrReservation::query()->whereKey($expired->id)->exists());
        $this->get($expired->verification_url)->assertNotFound();
        $this->get($cancelled->verification_url)->assertNotFound();
    }

    public function test_each_url_is_bound_once_to_the_exact_revision_even_after_replacement(): void
    {
        $qr = app(ArchiveQr::class);
        $actor = $this->member->user;
        $first = $qr->reserve($actor);
        $second = $qr->reserve($actor);
        $revision = $this->action->execute($actor, $this->data(['qr_reservation_id' => $first->id]));
        $this->assertTrue($revision->archiveQr->is($first));
        $qr->cancel($actor, $first->id);
        $this->assertReservationRejected($first, $this->member);
        try {
            $this->action->execute($actor, $this->data(['qr_reservation_id' => $second->id, 'expected_revision_id' => $revision->id]));
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('revision', $e->errors());
        }
        $this->get($second->verification_url)->assertNotFound();
        $this->activate($this->member);
        $this->action->execute($actor, $this->data(['qr_reservation_id' => $second->id, 'expected_revision_id' => $revision->id, 'revision' => '03']));
        $this->travel(25)->hours();
        $qr->reserve($actor);
        $this->get($first->verification_url)->assertOk()->assertSee('Certificado substituído no acervo');
        $this->get($second->verification_url)->assertOk()->assertSee('Certificado vigente no acervo');
        $this->get(route('certificates.public-verification', ['token' => $first->public_token]))->assertNotFound();
    }

    private function assertReservationRejected(ArchiveQrReservation $reservation, TenantMembership $member): void
    {
        try {
            $this->action->execute($member->user, $this->data(['qr_reservation_id' => $reservation->id]));
            $this->fail('Invalid reservation accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('qr_reservation_id', $exception->errors());
        }
    }
}
