<?php

namespace App\Services\Documents;

use App\Models\CertificateRevision;
use App\Services\Certificates\PressureGaugeTemplate;
use App\Services\Proposals\ProposalSnapshot;
use App\Services\Tenancy\TenantContext;
use Dom\HTMLDocument;
use InvalidArgumentException;
use Spatie\Browsershot\Browsershot;

class PdfRenderer
{
    public const ORDER_TEMPLATE = 'pdf.work-order-v3';

    public const ORDER_TEMPLATES = ['pdf.work-order-v1', 'pdf.work-order-v2', self::ORDER_TEMPLATE];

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

        if (PressureGaugeTemplate::isNumbered($revision->template)) {
            throw_unless($revision->public_token && $revision->verification_url && $revision->certificate->number, InvalidArgumentException::class);

            return $this->renderHtml(view($revision->template->renderer_key, [
                'revision' => $revision, 'qr' => base64_encode(app(QrCode::class)->encode($revision->verification_url)),
            ])->render(), in_array($revision->template->renderer_key, [PressureGaugeTemplate::REFERENCE_RENDERER_V2, PressureGaugeTemplate::REFERENCE_RENDERER_V3], true)
                ? 'SEM VALIDADE TÉCNICA'
                : 'DEMONSTRAÇÃO • SEM VALIDADE TÉCNICA');
        }

        return $this->renderHtml(view($revision->template->renderer_key, ['revision' => $revision])->render(), 'RASCUNHO • SEM VALIDADE TÉCNICA');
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

    private function renderHtml(string $html, ?string $header, ?string $proposalTemplate = null): string
    {
        $this->assertEmbeddedAssets($html);

        $shot = Browsershot::html($html)
            ->setNodeModulePath(base_path('node_modules'))
            ->disableJavascript()
            ->allowLocalFileAccess(false)
            ->blockUrls(['http:', 'https:', 'ftp:', 'ws:', 'wss:'])
            ->disableRedirects()
            ->addChromiumArguments(['disable-background-networking', 'disable-sync', 'no-pings', 'host-resolver-rules' => 'MAP * ~NOTFOUND'])
            ->format('A4')->showBackground()->timeout(60);

        if ($header === null) {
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
