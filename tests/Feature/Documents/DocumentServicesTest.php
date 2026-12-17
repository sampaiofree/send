<?php

namespace Tests\Feature\Documents;

use App\Services\Documents\DemoDocument;
use App\Services\Documents\ExternalPdfDemo;
use App\Services\Documents\PdfRenderer;
use App\Services\Documents\PdfValidator;
use App\Services\Documents\QrCode;
use FPDF;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Tests\TestCase;
use Zxing\QrReader;

class DocumentServicesTest extends TestCase
{
    public function test_qr_decodes_to_configured_demo_url_and_page_exposes_only_demo_status(): void
    {
        config(['documents.verification_url' => 'https://verification.example.test']);
        $qr = app(QrCode::class);

        foreach (config('documents.demo_tokens') as $token) {
            $this->assertTrue(Str::isUuid($token));
            $expected = 'https://verification.example.test/demo-verification/'.$token;
            $this->assertSame($expected, $qr->url($token));
            $this->assertSame($expected, (new QrReader($qr->png($token), QrReader::SOURCE_TYPE_BLOB, false))->text());
            $this->get('/demo-verification/'.$token)->assertOk()->assertSee('Sem validade técnica')
                ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex');
        }
        $this->get('/demo-verification/'.Str::uuid())->assertNotFound();
    }

    public function test_demo_verification_route_is_disabled_in_production(): void
    {
        $this->app->instance('env', 'production');
        try {
            $this->get('/demo-verification/'.config('documents.demo_tokens')[0])->assertNotFound();
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_invalid_chrome_binary_fails_without_pdf(): void
    {
        config(['documents.chrome_path' => '/nonexistent/send-demo-chromium']);
        $this->expectException(ProcessFailedException::class);
        app(PdfRenderer::class)->render('pdf.demo-v1', new DemoDocument(1));
    }

    public function test_real_chromium_renders_a4_and_multiple_pages(): void
    {
        config(['documents.verification_url' => 'https://verification.example.test']);
        $renderer = app(PdfRenderer::class);
        $validator = app(PdfValidator::class);
        foreach ([1, 2] as $variant) {
            $bytes = $renderer->render('pdf.demo-v1', new DemoDocument($variant));
            $reader = $validator->inspect($bytes);
            if ($variant === 1) {
                $this->assertSame(1, $reader->getPageCount());
            } else {
                $this->assertGreaterThan(1, $reader->getPageCount());
            }
            $box = $reader->getPage(1)->getBoundary();
            $this->assertEqualsWithDelta(595.28, $box->getWidth(), 1);
            $this->assertEqualsWithDelta(841.89, $box->getHeight(), 1);
        }
    }

    public function test_renderer_rejects_arbitrary_template_and_variant(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(PdfRenderer::class)->render('../../.env', new DemoDocument(1));
    }

    public function test_renderer_rejects_local_subresource_even_if_template_is_compromised(): void
    {
        // Override only the server template in this test. Normal inputs cannot
        // supply HTML or paths to the renderer.
        $dir = sys_get_temp_dir().'/send-pdf-template-'.Str::uuid();
        mkdir($dir);
        mkdir($dir.'/pdf');
        $path = $dir.'/pdf/demo-v1.blade.php';
        file_put_contents($path, '<html><img src="file:///etc/passwd"></html>');
        $finder = app('view')->getFinder();
        $originalPaths = $finder->getPaths();
        $finder->prependLocation($dir);
        $finder->flush();
        try {
            foreach (['file:///etc/passwd', 'https://example.invalid/private.png', 'http://127.0.0.1/tenant/private.png'] as $source) {
                file_put_contents($path, '<html><img src="'.$source.'"></html>');
                $compiled = app('blade.compiler')->getCompiledPath($path);
                if (is_file($compiled)) {
                    unlink($compiled);
                }
                try {
                    app(PdfRenderer::class)->render('pdf.demo-v1', new DemoDocument(1));
                    $this->fail('External resource accepted');
                } catch (\InvalidArgumentException) {
                    $this->addToAssertionCount(1);
                }
            }
        } finally {
            $finder->setPaths($originalPaths);
            $finder->flush();
            unlink($path);
            rmdir($dir.'/pdf');
            rmdir($dir);
        }
    }

    public function test_import_creates_new_copy_and_preserves_original(): void
    {
        $pdf = new FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->Cell(0, 10, 'Synthetic external document');
        $original = $pdf->Output('S');
        $hash = hash('sha256', $original);
        $result = app(ExternalPdfDemo::class)->appendVerificationPage($original, config('documents.demo_tokens')[0]);
        $this->assertSame($hash, hash('sha256', $original));
        $this->assertNotSame($hash, hash('sha256', $result));
        $this->assertSame(2, app(PdfValidator::class)->inspect($result)->getPageCount());
    }

    public function test_valid_signature_fixture_is_rejected_before_import(): void
    {
        $path = base_path('tests/Fixtures/documents/fictitious-signed.pdf');
        $original = file_get_contents($path);
        $hash = hash_file('sha256', $path);
        $this->assertSame(1, app(PdfValidator::class)->inspect($original)->getPageCount());
        try {
            app(ExternalPdfDemo::class)->appendVerificationPage($original, config('documents.demo_tokens')[0]);
            $this->fail('Signed PDF was accepted');
        } catch (ValidationException) {
            $this->assertSame($hash, hash_file('sha256', $path));
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_invalid_and_oversized_pdf_are_rejected(): void
    {
        // Build the oversized test input in a single buffer to avoid
        // exhausting PHP's test-process memory after the customer UI suite.
        $oversized = str_pad('%PDF-1.4', 20 * 1024 * 1024 + 1, 'A');
        foreach (str_split('%%EOF') as $index => $character) {
            $oversized[strlen($oversized) - 5 + $index] = $character;
        }

        foreach (['not a pdf', "%PDF-1.4\n%%EOF", $oversized] as $invalid) {
            try {
                app(PdfValidator::class)->inspect($invalid);
                $this->fail('Invalid PDF accepted');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
