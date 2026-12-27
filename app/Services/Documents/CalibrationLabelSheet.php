<?php

namespace App\Services\Documents;

use App\Models\CertificateRevision;
use Illuminate\Validation\ValidationException;

final class CalibrationLabelSheet
{
    public const TEMPLATE = 'pdf.calibration-label-proof-v1';

    /** Only a proof template exists. Paper dimensions never authorize an official issue. */
    public static function proof(CertificateRevision $revision, string $qr): array
    {
        $width = filter_var(config('documents.calibration_label.width_mm'), FILTER_VALIDATE_FLOAT);
        $height = filter_var(config('documents.calibration_label.height_mm'), FILTER_VALIDATE_FLOAT);
        if (! $height || $height <= 0 || $width <= $height || ! is_finite($width) || ! is_finite($height)) {
            throw ValidationException::withMessages(['label' => 'Confira a largura e a altura em milímetros do papel em paisagem.']);
        }

        $issuer = $revision->issuer_snapshot;
        $sheet = [
            'proof' => true, 'width_mm' => $width, 'height_mm' => $height,
            'number' => $revision->certificate->number->display_number,
            'revision' => str_pad((string) $revision->revision_no, 2, '0', STR_PAD_LEFT),
            // The printed instrument identifier is pending customer confirmation.
            'tag' => '',
            'performed_on' => $revision->performed_on->format('d/m/Y'),
            'next_due_date' => $revision->next_due_date?->format('d/m/Y') ?? 'Não definida',
            'classification' => $revision->classification,
            'issuer' => ($issuer['trade_name'] ?? null) ?: $issuer['legal_name'],
            'qr' => 'data:image/png;base64,'.base64_encode($qr),
        ];
        $logo = empty($issuer['logo']) ? null : DocumentLogo::png($issuer);
        $issuerLines = $logo ? [] : self::issuerLines($sheet['issuer']);
        $size = min($width / 55, $height / 30);
        $fields = [];
        foreach (['Nº do Instrumento' => 'tag', 'Nº do Certificado' => 'number', 'Data da Calibração' => 'performed_on', 'Próxima Calibração' => 'next_due_date'] as $name => $key) {
            $fields[] = ['name' => $name, 'value' => $sheet[$key], 'font' => self::fit($sheet[$key], $size)];
        }

        return $sheet + ['html' => view(self::TEMPLATE, $sheet + compact('logo', 'issuerLines', 'fields', 'size'))->render()];
    }

    /** GD at 72 pt and 96 dpi gives a 96 px em. The same local face is embedded in the proof. */
    private static function widthInEm(string $value): float
    {
        $bounds = imagettfbbox(72, 0, resource_path('pdf/gauge-v4/cambria-bold-subset.ttf'), $value);

        return max(1, $bounds[2] - $bounds[0]) / 96;
    }

    private static function issuerLines(string $issuer): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($issuer)) as $word) {
            $next = trim($line.' '.$word);
            if (self::widthInEm($next) * 1.8 > 21) {
                if ($line === '' || count($lines) >= 2 || self::widthInEm($word) * 1.8 > 21) {
                    throw ValidationException::withMessages(['label' => 'O nome da empresa não cabe na prova. Solicite a revisão do modelo da etiqueta.']);
                }
                $lines[] = $line;
                $next = $word;
            }
            $line = $next;
        }

        return [...$lines, $line];
    }

    private static function fit(string $value, float $size): float
    {
        // Reserve 24 mm for each value on the reference proof. Never ellipsize identifiers.
        $points = floor(min(8, 24 * 72 / 25.4 / self::widthInEm($value)) * $size * 10) / 10;
        if ($points < 5 || preg_match('/[[:cntrl:]]/u', $value)) {
            throw ValidationException::withMessages(['label' => 'Os dados não cabem no tamanho da prova. Confira o número do certificado e as medidas do papel.']);
        }

        return $points;
    }
}
