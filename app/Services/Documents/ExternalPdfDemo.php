<?php

namespace App\Services\Documents;

use Illuminate\Validation\ValidationException;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Throwable;

final readonly class ExternalPdfDemo
{
    public function __construct(private PdfValidator $validator, private QrCode $qr) {}

    public function appendVerificationPage(string $original, string $token): string
    {
        abort_unless(app()->environment(['local', 'testing']) && in_array($token, config('documents.demo_tokens'), true), 403);
        $this->validator->inspect($original, forImport: true);
        $temporary = tempnam(sys_get_temp_dir(), 'send-qr-');
        throw_unless(is_string($temporary), \RuntimeException::class);
        try {
            file_put_contents($temporary, $this->qr->png($token));
            $pdf = new Fpdi;
            $pages = $pdf->setSourceFile(StreamReader::createByString($original));
            for ($page = 1; $page <= $pages; $page++) {
                $template = $pdf->importPage($page);
                $size = $pdf->getTemplateSize($template);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($template);
            }
            $pdf->AddPage('P', 'A4');
            $pdf->SetFont('Helvetica', 'B', 16);
            $pdf->Cell(0, 12, 'DEMONSTRACAO - SEM VALIDADE TECNICA', 0, 1, 'C');
            $pdf->SetFont('Helvetica', '', 12);
            $pdf->Cell(0, 10, 'Pagina adicional de verificacao ficticia', 0, 1, 'C');
            $pdf->Image($temporary, 80, 50, 50, 50, 'PNG');
            $result = $pdf->Output('S');
            $this->validator->inspect($result);

            return $result;
        } catch (Throwable) {
            throw ValidationException::withMessages(['pdf' => 'PDF externo incompatível com a prova de inserção de QR.']);
        } finally {
            unlink($temporary);
        }
    }
}
