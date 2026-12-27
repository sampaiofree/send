<?php

namespace Tests\Feature\Certificates;

use App\Actions\Certificates\CancelCertificateRevision;
use App\Actions\Certificates\CreateCertificateRevision;
use App\Actions\Certificates\ImportExistingCertificate;
use App\Actions\Certificates\PrintCalibrationLabel;
use App\Actions\Certificates\PublishCertificateRevision;
use App\Enums\PermissionKey;
use App\Filament\Resources\CertificateResource\Pages\ListCertificates;
use App\Filament\Resources\CertificateResource\Pages\ListPublishedCertificates;
use App\Filament\Resources\CertificateResource\Pages\PrintCertificateLabel;
use App\Models\Certificate;
use App\Models\TenantMembership;
use App\Services\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Zxing\QrReader;

trait ChecksCalibrationLabel
{
    private function publishForLabel(): Certificate
    {
        Storage::fake('private');
        Queue::fake();
        $this->member->tenant->update(['slug' => 'empresa-'.Str::lower(Str::random(12)), 'trade_name' => 'Laboratório de demonstração']);
        $this->activate($this->member);
        $certificate = $this->approveNumberedCertificate();
        $this->publishApprovedLabelCertificate($certificate);
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);

        return $certificate;
    }

    private function publishApprovedLabelCertificate(Certificate $certificate): void
    {
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $this->activate($publisher);
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($publisher->user, $certificate, $certificate->workingRevision()->sole()->workflowFingerprint());
        $publish->process($publisher->user, $request->id, $request->request_key);
        $this->activate($this->member);
        $this->assertSame('published', $certificate->refresh()->publishedRevision?->status);
    }

    private function assertAccreditedLabelWithoutDueDate(Certificate $certificate): void
    {
        Queue::fake();
        $this->publishApprovedLabelCertificate($certificate);
        $this->roleFor($this->member, PermissionKey::CertificatesPrintLabel);
        $labels = app(PrintCalibrationLabel::class);
        $id = $certificate->current_published_revision_id;
        $sheet = $labels->preview($this->member->user, $certificate, $id);
        $this->assertSame('accredited', $sheet['classification']);
        $this->assertSame('Não definida', $sheet['next_due_date']);
        $this->assertStringNotContainsString('CAL 0771', $sheet['html']);
        $this->assertStringStartsWith('%PDF-', $labels->execute($this->member->user, $certificate, $id, $sheet['fingerprint']));
    }

    public function test_calibration_label_preserves_the_publication_and_prints_the_exact_qr_during_revision(): void
    {
        $certificate = $this->publishForLabel();
        $revision = $certificate->publishedRevision;
        $before = $revision->getAttributes();
        $original = Storage::disk('private')->get($revision->finalPdf->storage_key);
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::CertificatesPrintLabel, PermissionKey::CertificatesRevise);
        $draft = app(CreateCertificateRevision::class)->execute($actor, $certificate, $revision->id, 'Correção de teste');
        $this->asset->update(['tag' => 'TAG-ATUAL']);
        Livewire::test(ListCertificates::class)->assertTableActionVisible('printLabel', $certificate)
            ->assertSee('Imprimir etiqueta da revisão 00');
        Livewire::test(ListPublishedCertificates::class)->assertTableActionVisible('printLabel', $certificate)
            ->assertSee('Imprimir etiqueta')->assertDontSee('Imprimir etiqueta da revisão 00');
        $labels = app(PrintCalibrationLabel::class);
        $sheet = $labels->preview($actor, $certificate, $revision->id);
        $this->assertSame('', $sheet['tag']);
        $this->assertStringNotContainsString('MAN-DOC', $sheet['html']);
        $this->assertStringNotContainsString('TAG-ATUAL', $sheet['html']);
        $this->assertSame('03/01/2025', $sheet['performed_on']);
        $this->assertSame('03/02/2027', $sheet['next_due_date']);
        $this->assertSame($certificate->number->display_number, $sheet['number']);
        $this->assertTrue($sheet['proof']);
        $params = ['record' => $certificate->id, 'revision' => $revision->id];
        $component = Livewire::withQueryParams(['lista' => 'published', 'search' => 'MAN', 'page' => '2'])
            ->test(PrintCertificateLabel::class, $params)->assertSee('Revisão 00 publicada')
            ->assertSee('Voltar aos publicados')->assertSee('search=MAN')->assertSee('page=2')
            ->assertActionVisible('downloadLabel')->callAction('downloadLabel')
            ->assertFileDownloaded("etiqueta-{$revision->id}.pdf", contentType: 'application/pdf');
        $pdf = base64_decode($component->effects['download']['content']);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->checkLabelPdf($pdf, $revision->verification_url);
        if (env('LABEL_SCREENSHOTS')) {
            $directory = base_path('docs/evidencias/Etiqueta-de-calibracao/2026-12-27');
            File::ensureDirectoryExists($directory);
            file_put_contents($directory.'/prova.pdf', $pdf);
        }
        $labels->execute($actor, $certificate, $revision->id, $sheet['fingerprint']);
        $events = DB::table('activity_logs')->where('action', 'certificate.label_generated')->where('subject_id', $revision->id)->get();
        $this->assertCount(2, $events);
        $this->assertStringNotContainsString($revision->public_token, $events->toJson());
        $this->assertSame($before, $revision->fresh()->getAttributes());
        $this->assertSame($original, Storage::disk('private')->get($revision->finalPdf->storage_key));
        Livewire::test(PrintCertificateLabel::class, ['record' => $certificate->id, 'revision' => $draft->id])
            ->assertSee('Etiqueta indisponível')->assertActionHidden('downloadLabel');
    }

    private function checkLabelPdf(string $pdf, string $url): void
    {
        $tools = new ExecutableFinder;
        if ($extract = $tools->find('pdftotext')) {
            $text = (new Process([$extract, '-', '-'], input: $pdf))->mustRun()->getOutput();
            $this->assertStringNotContainsString('MAN-DOC', $text);
            $this->assertStringNotContainsString($this->asset->internal_code, $text);
            $this->assertStringNotContainsString('SERIE-DEMO', $text);
            $this->assertStringContainsString('03/02/2027', $text);
            $this->assertSame(1, substr_count($text, "\f"));
        }
        if ($render = $tools->find('pdftoppm')) {
            $png = (new Process([$render, '-singlefile', '-r', '450', '-png', '-'], input: $pdf))->mustRun()->getOutput();
            $this->assertSame($url, (new QrReader($png, QrReader::SOURCE_TYPE_BLOB, false))->text(['TRY_HARDER' => true]));
        }
    }

    public function test_calibration_label_browser_and_archive_actions(): void
    {
        $this->member->user->update(['name' => 'Operador de teste']);
        $certificate = $this->publishForLabel();
        $this->roleFor($this->member, PermissionKey::CertificatesPrintLabel, PermissionKey::CertificatesImportExisting, PermissionKey::CertificatesPublish);
        $certificate->customer->update(['legal_name' => 'Horizonte Sul Serviços Marítimos e Engenharia Industrial Ltda.']);
        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, 'Acervo de teste');
        $archive = app(ImportExistingCertificate::class)->execute($this->member->user, [
            'customer_id' => $certificate->customer_id, 'revision' => '02', 'number' => 'ARQ-000123/2025',
            'classification' => 'accredited', 'issue_date' => '2025-02-04',
            'pdf' => UploadedFile::fake()->createWithContent('original.pdf', $pdf->Output('S')),
        ]);
        $this->assertDenied(fn () => app(PrintCalibrationLabel::class)->preview($this->member->user, $archive->certificate, $archive->id));
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $url = 'https://localhost/app/'.$this->member->tenant->slug.'/certificates';
        $list = $this->get($url)->assertOk()->assertSee('Imprimir etiqueta')->assertSee('Vincular equipamento')->getContent();
        Livewire::flushState();
        $this->activate($this->member);
        $label = $this->get($url."/{$certificate->id}/label/{$certificate->current_published_revision_id}?lista=index")
            ->assertOk()->assertSee('Baixar PDF da etiqueta')->getContent();
        $input = new InputStream;
        $input->write(json_encode(compact('list', 'label', 'url'), JSON_THROW_ON_ERROR)."\n");
        $process = new Process(['node', base_path('tests/Browser/certificate-list.cjs')], base_path(), input: $input, timeout: 60);
        $buffer = '';
        $process->run(function ($type, $chunk) use (&$buffer, $input) {
            if ($type !== Process::OUT) {
                return;
            }
            $buffer .= $chunk;
            while (($end = strpos($buffer, "\n")) !== false) {
                $payload = json_decode(substr($buffer, 0, $end), true, flags: JSON_THROW_ON_ERROR);
                $buffer = substr($buffer, $end + 1);
                Livewire::flushState();
                $this->activate($this->member);
                $response = $this->postJson('https://localhost'.app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true']);
                $input->write($response->assertOk()->getContent()."\n");
            }
        });
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
    }

    public function test_calibration_label_requires_view_and_print_grants_in_the_active_company_and_mode(): void
    {
        $this->asset->update(['tag' => null]);
        $this->item->update(['asset_snapshot' => array_replace($this->item->asset_snapshot, ['tag' => null])]);
        $certificate = $this->publishForLabel();
        $revision = $certificate->publishedRevision;
        $labels = app(PrintCalibrationLabel::class);
        $actor = $this->member->user;
        $path = '/app/'.$this->member->tenant->slug."/certificates/{$certificate->id}/label/{$revision->id}";
        Livewire::test(ListCertificates::class)->assertTableActionHidden('printLabel', $certificate);
        $this->get($path)->assertForbidden();
        $this->activate($this->member);
        $printer = $this->reviewer(PermissionKey::CertificatesPrintLabel);
        $this->activate($printer);
        $this->assertDenied(fn () => $labels->preview($printer->user, $certificate, $revision->id));
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::CertificatesPrintLabel, PermissionKey::CertificatesReview);
        $this->assertDenied(fn () => $labels->preview($other->user, $certificate, $revision->id));
        $this->defineApprovalOwner();
        $preview = $labels->preview($actor, $certificate, $revision->id);
        $this->assertSame('', $preview['tag']);
        $restricted = $this->roleWith([PermissionKey::CertificatesDraft]);
        app(TenantContext::class)->activate($actor, $this->member->tenant, $restricted->id);
        $this->assertDenied(fn () => $labels->execute($actor, $certificate, $revision->id, $preview['fingerprint']));
    }

    public function test_calibration_label_rejects_a_stale_proof_cancellation_and_ambiguous_intervention(): void
    {
        $certificate = $this->publishForLabel();
        $this->roleFor($this->member, PermissionKey::CertificatesPrintLabel, PermissionKey::CertificatesCancel);
        $actor = $this->member->user;
        $revision = $certificate->publishedRevision;
        $labels = app(PrintCalibrationLabel::class);
        $preview = $labels->preview($actor, $certificate, $revision->id);
        $page = Livewire::test(PrintCertificateLabel::class, ['record' => $certificate->id, 'revision' => $revision->id]);
        config(['documents.calibration_label.width_mm' => 60]);
        $page->callAction('downloadLabel')->assertNoFileDownloaded()->assertNotified('Não foi possível gerar a etiqueta');
        $this->anotherItem();
        try {
            $labels->preview($actor, $certificate, $revision->id);
            $this->fail('Uma ocorrência ambígua não pode produzir etiqueta.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('label', $error->errors());
        }
        app(CancelCertificateRevision::class)->execute($actor, $certificate, $revision->id, 'Cancelamento fictício');
        $this->assertDenied(fn () => $labels->execute($actor, $certificate, $revision->id, $preview['fingerprint']));
        $this->assertDatabaseMissing('activity_logs', ['subject_id' => $revision->id, 'action' => 'certificate.label_generated']);
    }
}
