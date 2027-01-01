<?php

namespace App\Services\Documents;

use App\Models\CertificateRevision;
use App\Services\Proposals\ProposalSnapshot;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Spatie\Browsershot\Browsershot;

class PdfRenderer
{
    public const ORDER_TEMPLATE = 'pdf.work-order-v5';

    public const ORDER_TEMPLATES = ['pdf.work-order-v1', 'pdf.work-order-v2', 'pdf.work-order-v3', 'pdf.work-order-v4', self::ORDER_TEMPLATE];

    public function renderCertificateDraft(CertificateRevision $revision): string
    {
        $sheet = CertificateSheet::fromDraft($revision);

        return $this->renderHtml($sheet->html, $sheet->printHeader);
    }

    public function renderCalibrationLabel(array $sheet): string
    {
        throw_unless($sheet['proof'] === true, InvalidArgumentException::class);

        return $this->renderHtml($sheet['html'], null, label: $sheet);
    }

    public function renderProposal(array $snapshot, bool $draft): string
    {
        throw_unless(($snapshot['issuer']['id'] ?? null) === app(TenantContext::class)->tenantId()
            && hash_equals(ProposalSnapshot::templateChecksum($snapshot['template']), $snapshot['template_checksum'])
            && ($draft || filled($snapshot['number'])), InvalidArgumentException::class);
        $logo = ProposalSnapshot::logo($snapshot);

        return $this->renderHtml(view($snapshot['template'], ['snapshot' => $snapshot, 'draft' => $draft, 'logo' => $logo])->render(),
            ProposalSnapshot::usesSharedSheet($snapshot['template']) ? null : ($draft ? 'RASCUNHO • DEMONSTRAÇÃO' : 'PROPOSTA • DEMONSTRAÇÃO'),
            $snapshot['template']);
    }

    public function renderOrder(array $snapshot, string $template = self::ORDER_TEMPLATE): string
    {
        throw_unless(in_array($template, self::ORDER_TEMPLATES, true), InvalidArgumentException::class);
        throw_unless(($snapshot['tenant']['id'] ?? null) === app(TenantContext::class)->tenantId() && filled($snapshot['number'] ?? null), InvalidArgumentException::class);

        return $this->renderHtml(view($template, compact('snapshot'))->render(), 'ORDEM DE SERVIÇO');
    }

    public function renderCustodyReceipt(array $snapshot, CarbonImmutable $issuedAt): string
    {
        throw_unless($snapshot['tenant_id'] === app(TenantContext::class)->tenantId(), InvalidArgumentException::class);

        $issuedAt = $issuedAt->setTimezone($snapshot['timezone']);

        return $this->renderHtml(view('pdf.custody-receipt-v1', compact('snapshot', 'issuedAt'))->render(), 'RECIBO DE ENTREGA DE EQUIPAMENTOS');
    }

    private function renderHtml(string $html, ?string $header, ?string $proposalTemplate = null, ?array $label = null): string
    {
        DocumentHtml::assertEmbeddedAssets($html);

        $shot = Browsershot::html($html)
            ->setNodeModulePath(base_path('node_modules'))
            ->disableJavascript()
            ->allowLocalFileAccess(false)
            ->blockUrls(['http:', 'https:', 'ftp:', 'ws:', 'wss:'])
            ->disableRedirects()
            ->addChromiumArguments(['disable-background-networking', 'disable-sync', 'no-pings', 'host-resolver-rules' => 'MAP * ~NOTFOUND'])
            ->format('A4')->showBackground()->timeout(60);

        if ($header === null && $proposalTemplate === null) {
            // The calibration sheet owns its margins, page counters and running identification.
            $shot->margins(0, 0, 0, 0)->setOption('preferCSSPageSize', true);
        } elseif ($header === null) {
            // Only the trusted driver runs the shared paginator. JavaScript in the document remains disabled.
            $paginate = file_get_contents(resource_path(ProposalSnapshot::paginationScript($proposalTemplate)));
            $shot->margins(0, 0, 0, 0)->setOption('preferCSSPageSize', true)
                ->waitForFunction("($paginate)(document.querySelector('.proposal-sheets'))", timeout: 15000);
        } else {
            $shot->margins(16, 15, 18, 15)->showBrowserHeaderAndFooter()
                ->headerHtml('<div style="font-family:Arial,sans-serif;font-size:10px;width:100%;text-align:center">'.e($header).'</div>')
                ->footerHtml('<div style="font-family:Arial,sans-serif;font-size:10px;width:100%;text-align:center">Página <span class="pageNumber"></span> / <span class="totalPages"></span></div>');
        }

        if ($path = config('documents.chrome_path')) {
            $shot->setChromePath($path);
        }

        $bytes = $shot->pdf();
        $pdf = app(PdfValidator::class)->inspect($bytes);
        if ($label) {
            [$width, $height] = $pdf->getPage(1)->getWidthAndHeight();
            // Chromium rounds paper dimensions to device pixels.
            if ($pdf->getPageCount() !== 1 || abs($width * 25.4 / 72 - $label['width_mm']) > 0.5
                || abs($height * 25.4 / 72 - $label['height_mm']) > 0.5) {
                throw ValidationException::withMessages(['label' => 'O PDF não corresponde a uma etiqueta no tamanho configurado. Confira as medidas e tente novamente.']);
            }
        }

        return $bytes;
    }
}
