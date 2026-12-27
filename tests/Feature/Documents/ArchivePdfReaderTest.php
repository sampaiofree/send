<?php

namespace Tests\Feature\Documents;

use App\Services\Documents\ArchivePdfReader;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Symfony\Component\Process\Process;
use Tests\Fixtures\CompressedArchivePdf;
use Tests\TestCase;

class ArchivePdfReaderTest extends TestCase
{
    public function test_encryption_with_an_empty_open_password_is_still_rejected(): void
    {
        $original = base_path('tests/Fixtures/documents/archive-compressed.pdf');
        $encrypt = new Process([config('documents.qpdf_path'), '--encrypt', '', 'fictitious-owner', '256', '--', $original, '-']);
        $bytes = $encrypt->mustRun()->getOutput();
        $this->assertStringContainsString('/Encrypt', $bytes);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('criptografado');
        app(ArchivePdfReader::class)->expand($bytes);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_oversized_inspection_copy_is_refused(): void
    {
        // Repetitive page metadata expands both in its container and as a separate object.
        $bytes = CompressedArchivePdf::make('/Subject ('.str_repeat('A', 11 * 1024 * 1024).')');
        $this->assertLessThan(1024 * 1024, strlen($bytes));
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('20 MB após a descompressão');
        app(ArchivePdfReader::class)->expand($bytes);
    }
}
