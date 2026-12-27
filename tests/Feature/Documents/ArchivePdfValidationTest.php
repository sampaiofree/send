<?php

namespace Tests\Feature\Documents;

use App\Services\Documents\PdfValidator;
use FPDF;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Fixtures\CompressedArchivePdf;
use Tests\TestCase;

class ArchivePdfValidationTest extends TestCase
{
    private function rejected(string $bytes, string $reason): void
    {
        try {
            app(PdfValidator::class)->inspectArchive($bytes);
            $this->fail('Invalid archive PDF accepted.');
        } catch (ValidationException $error) {
            $this->assertSame(['pdf'], array_keys($error->errors()));
            $message = $error->errors()['pdf'][0];
            $this->assertStringContainsString($reason, $message);
            $this->assertStringNotContainsString('FPDI', $message);
            $this->assertStringNotContainsString('example.test', $message);
        }
    }

    public function test_file_structure_page_number_and_limits_are_reported_separately(): void
    {
        $this->rejected('not a PDF', 'não foi reconhecido como PDF');
        $this->rejected("%PDF-1.4\ntruncated", 'marcador de fim');
        $this->rejected("%PDF-1.4\n%%EOF", 'índice interno');
        $pdf = new FPDF;
        $pdf->AddPage();
        $pdf->AddPage();
        $bytes = $pdf->Output('S');
        $offset = strrpos($bytes, '/Contents');
        $this->assertNotFalse($offset);
        $this->rejected(substr_replace($bytes, '/NoStream', $offset, 9), 'conteúdo da página 2');
        $long = new FPDF;
        for ($i = 0; $i < 101; $i++) {
            $long->AddPage();
        }
        $this->rejected($long->Output('S'), '101 páginas');
    }

    public function test_compressed_index_and_encryption_have_separate_diagnostics(): void
    {
        $header = "%PDF-1.7\n";
        $index = "1 0 obj\n<< /Type /XRef /Size 2 /Length 1 >>\nstream\n0\nendstream\nendobj\nstartxref\n".strlen($header)."\n%%EOF";
        $this->rejected($header.$index, 'índice comprimido');
        $this->rejected($header.str_replace('/Size', '/Encrypt 2 0 R /Size', $index), 'criptografado');
    }

    public function test_only_archive_import_accepts_compressed_pages_and_indexes(): void
    {
        $bytes = file_get_contents(base_path('tests/Fixtures/documents/archive-compressed.pdf'));
        $this->assertStringContainsString('/ObjStm', $bytes);
        $this->assertStringContainsString('/Type /XRef', $bytes);
        $validator = app(PdfValidator::class);
        $validator->inspectArchive($bytes);
        $validator->inspectArchive(CompressedArchivePdf::make(hybrid: true, escaped: true));
        foreach ([false, true] as $forImport) {
            try {
                $validator->inspect($bytes, $forImport);
                $this->fail('Technical PDF processing should not use archive expansion.');
            } catch (ValidationException $error) {
                $this->assertStringContainsString('índice comprimido', $error->errors()['pdf'][0]);
            }
        }
    }

    public function test_expansion_rejects_a_broken_index_blank_page_or_too_many_pages(): void
    {
        $invalid = preg_replace('/startxref\s+\d+/', "startxref\n1", CompressedArchivePdf::make());
        $this->rejected($invalid, 'índice comprimido');
        $this->rejected(CompressedArchivePdf::make(blank: true), 'conteúdo da página 1');
        $this->rejected(CompressedArchivePdf::make(pages: 101), '101 páginas');
    }

    #[TestWith(['/Names << /J#61vaScript << /Names [] >> >>', 'JavaScript'])]
    #[TestWith(['/Names << /EmbeddedFiles << /Names [] >> >>', 'arquivos incorporados'])]
    #[TestWith(['/OpenAction << /S /GoTo /D [7 0 R /Fit] >>', 'ações automáticas'])]
    #[TestWith(['/AA << /WC << /S /JavaScript /JS (example.test) >> >>', 'ações automáticas'])]
    public function test_restricted_features_hidden_inside_compressed_objects_are_rejected(string $catalog, string $description): void
    {
        $bytes = CompressedArchivePdf::make(catalog: $catalog, escaped: true);
        $this->assertStringNotContainsString($catalog, $bytes);
        $this->rejected($bytes, $description);
    }

    public function test_expanding_a_pdf_does_not_discard_restricted_features_in_the_original(): void
    {
        // qpdf discards comments, so the original must also be inspected.
        $bytes = str_replace('%%EOF', "% /J#53 example.test\n%%EOF", CompressedArchivePdf::make());
        $this->rejected($bytes, 'JavaScript');
    }

    #[TestWith(['J#53', 'JavaScript'])]
    #[TestWith(['OpenAction', 'ações automáticas'])]
    #[TestWith(['EmbeddedFiles', 'arquivos incorporados'])]
    #[TestWith(['FileAttachment', 'arquivos incorporados'])]
    #[TestWith(['XFA', 'formulários interativos'])]
    #[TestWith(['Launch', 'outros arquivos'])]
    #[TestWith(['RichMedia', 'multimídia'])]
    public function test_restricted_feature_is_identified_without_disclosing_content(string $feature, string $description): void
    {
        $bytes = file_get_contents(base_path('tests/Fixtures/documents/archive-signed-test.pdf'));
        app(PdfValidator::class)->inspectArchive($bytes);
        $this->rejected(str_replace('%%EOF', "% /$feature example.test\n%%EOF", $bytes), $description);
    }
}
