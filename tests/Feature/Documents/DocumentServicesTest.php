<?php

namespace Tests\Feature\Documents;

use App\Services\Documents\PdfRenderer;
use App\Services\Documents\PdfValidator;
use App\Services\Documents\QrCode;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Tests\TestCase;
use Zxing\QrReader;

class DocumentServicesTest extends TestCase
{
    public function test_qr_decodes_to_the_certificate_verification_url_only(): void
    {
        config(['documents.verification_url' => 'https://verification.example.test']);
        $qr = app(QrCode::class);
        foreach (['931ba9eb-5aed-4601-8ba7-18cf81e3d992', '45ba2b4f-4194-4c69-b8b9-ef7409bcda27', '8fd8f19f-19c1-4662-ade1-a1f9838b73b3'] as $token) {
            $expected = 'https://verification.example.test/certificate-verification/'.$token;
            $this->assertSame($expected, $qr->certificateUrl($token));
            $this->assertSame($expected, (new QrReader($qr->encode($expected), QrReader::SOURCE_TYPE_BLOB, false))->text(['TRY_HARDER' => true]));
        }
        $this->get('/demo-verification/'.Str::uuid())->assertNotFound();
        $this->assertArrayNotHasKey('send:preview', Artisan::all());
        $this->assertArrayNotHasKey('send:pdf-demo', Artisan::all());
    }

    private function render(string $html): string
    {
        return (new \ReflectionMethod(PdfRenderer::class, 'renderHtml'))->invoke(app(PdfRenderer::class), $html, null);
    }

    public function test_invalid_chrome_binary_fails_without_pdf(): void
    {
        config(['documents.chrome_path' => '/nonexistent/send-demo-chromium']);
        $this->expectException(ProcessFailedException::class);
        $this->render('<p>Documento</p>');
    }

    public function test_real_chromium_renders_a4_and_multiple_pages(): void
    {
        config(['documents.verification_url' => 'https://verification.example.test']);
        $validator = app(PdfValidator::class);
        foreach ([1, 2] as $variant) {
            $bytes = $this->render(str_repeat('<p style="break-after:page">Documento</p>', $variant));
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

    public function test_renderer_rejects_local_and_remote_subresources(): void
    {
        foreach (['file:///etc/passwd', 'https://example.invalid/private.png', 'http://127.0.0.1/tenant/private.png'] as $source) {
            try {
                $this->render('<html><img src="'.$source.'"></html>');
                $this->fail('External resource accepted');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_valid_signature_fixture_is_rejected_before_import(): void
    {
        $path = base_path('tests/Fixtures/documents/fictitious-signed.pdf');
        $original = file_get_contents($path);
        $hash = hash_file('sha256', $path);
        $this->assertSame(1, app(PdfValidator::class)->inspect($original)->getPageCount());
        try {
            app(PdfValidator::class)->inspect($original, true);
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
