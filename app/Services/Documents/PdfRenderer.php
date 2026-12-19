<?php

namespace App\Services\Documents;

use App\Models\CertificateRevision;
use App\Services\Certificates\PressureGaugeTemplate;
use App\Services\Tenancy\TenantContext;
use Dom\HTMLDocument;
use InvalidArgumentException;
use Spatie\Browsershot\Browsershot;

class PdfRenderer
{
    public function render(string $template, DemoDocument $document): string
    {
        throw_unless($template === 'pdf.demo-v1', InvalidArgumentException::class);

        $data = [
            'rows' => $document->rows(),
            'qr' => base64_encode(app(QrCode::class)->encode($document->verificationUrl)),
            'logo' => base64_encode(file_get_contents(resource_path('pdf/demo-logo.png'))),
        ];

        return $this->renderHtml(view($template, $data)->render(), 'DEMONSTRAÇÃO • SEM VALIDADE TÉCNICA');
    }

    public function renderCertificateDraft(CertificateRevision $revision): string
    {
        throw_unless($revision->tenant_id === app(TenantContext::class)->tenantId() && $revision->status === 'draft' && PressureGaugeTemplate::available(), InvalidArgumentException::class);
        PressureGaugeTemplate::assertRenderer($revision->template);

        if ($revision->template->renderer_key === PressureGaugeTemplate::NUMBERED_RENDERER) {
            throw_unless($revision->public_token && $revision->verification_url && $revision->certificate->number, InvalidArgumentException::class);

            return $this->renderHtml(view(PressureGaugeTemplate::NUMBERED_RENDERER, [
                'revision' => $revision, 'qr' => base64_encode(app(QrCode::class)->encode($revision->verification_url)),
            ])->render(), 'DEMONSTRAÇÃO • SEM VALIDADE TÉCNICA');
        }

        return $this->renderHtml(view(PressureGaugeTemplate::RENDERER, ['revision' => $revision])->render(), 'RASCUNHO • SEM VALIDADE TÉCNICA');
    }

    private function renderHtml(string $html, string $header): string
    {
        $this->assertEmbeddedAssets($html);

        $shot = Browsershot::html($html)
            ->setNodeModulePath(base_path('node_modules'))
            ->disableJavascript()
            ->allowLocalFileAccess(false)
            ->blockUrls(['http:', 'https:', 'ftp:', 'ws:', 'wss:'])
            ->disableRedirects()
            ->addChromiumArguments(['disable-background-networking', 'disable-sync', 'no-pings', 'host-resolver-rules' => 'MAP * ~NOTFOUND'])
            ->format('A4')->margins(16, 15, 18, 15)
            ->showBackground()->showBrowserHeaderAndFooter()
            ->headerHtml('<div style="font-family:Arial,sans-serif;font-size:10px;width:100%;text-align:center">'.e($header).'</div>')
            ->footerHtml('<div style="font-family:Arial,sans-serif;font-size:10px;width:100%;text-align:center">Demonstração | Página <span class="pageNumber"></span> / <span class="totalPages"></span></div>')
            ->timeout(60);

        if ($path = config('documents.chrome_path')) {
            $shot->setChromePath($path);
        }

        $bytes = $shot->pdf();
        app(PdfValidator::class)->inspect($bytes);

        return $bytes;
    }

    private function assertEmbeddedAssets(string $html): void
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        foreach ($document->getElementsByTagName('img') as $image) {
            throw_unless(str_starts_with($image->getAttribute('src') ?? '', 'data:image/png;base64,')
                && ! $image->hasAttribute('srcset'), InvalidArgumentException::class, 'Only embedded PNG images are permitted.');
        }

        foreach (['script', 'iframe', 'object', 'embed', 'link', 'base'] as $tag) {
            throw_unless($document->getElementsByTagName($tag)->length === 0, InvalidArgumentException::class, 'External or active document resources are prohibited.');
        }
    }
}
