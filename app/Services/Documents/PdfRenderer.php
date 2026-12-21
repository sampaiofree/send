<?php

namespace App\Services\Documents;

use App\Enums\FilePurpose;
use App\Models\CertificateRevision;
use App\Models\StoredFile;
use App\Services\Certificates\PressureGaugeTemplate;
use App\Services\Files\PrivateFileContents;
use App\Services\Proposals\ProposalSnapshot;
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

        if (PressureGaugeTemplate::isNumbered($revision->template)) {
            throw_unless($revision->public_token && $revision->verification_url && $revision->certificate->number, InvalidArgumentException::class);

            return $this->renderHtml(view($revision->template->renderer_key, [
                'revision' => $revision, 'qr' => base64_encode(app(QrCode::class)->encode($revision->verification_url)),
            ])->render(), 'DEMONSTRAÇÃO • SEM VALIDADE TÉCNICA');
        }

        return $this->renderHtml(view($revision->template->renderer_key, ['revision' => $revision])->render(), 'RASCUNHO • SEM VALIDADE TÉCNICA');
    }

    public function renderProposal(array $snapshot, bool $draft): string
    {
        throw_unless(($snapshot['issuer']['id'] ?? null) === app(TenantContext::class)->tenantId()
            && hash_equals(ProposalSnapshot::templateChecksum($snapshot['template']), $snapshot['template_checksum'])
            && ($draft || filled($snapshot['number'])), InvalidArgumentException::class);
        $logo = null;
        if ($reference = $snapshot['issuer']['logo']) {
            $file = StoredFile::query()->where('purpose', FilePurpose::CompanyLogo)->whereNull('customer_id')->where('status', 'ready')->findOrFail($reference['id']);
            throw_unless(hash_equals($reference['sha256'], $file->sha256), InvalidArgumentException::class);
            $bytes = app(PrivateFileContents::class)->read($file->tenant_id, $file->identifier, $file->disk, $file->storage_key, $file->size_bytes, $file->sha256);
            $image = @imagecreatefromstring($bytes);
            throw_unless($image !== false, InvalidArgumentException::class);
            imagesavealpha($image, true);
            ob_start();
            imagepng($image);
            $logo = base64_encode(ob_get_clean());
            unset($image);
        }

        return $this->renderHtml(view($snapshot['template'], ['snapshot' => $snapshot, 'draft' => $draft, 'logo' => $logo])->render(),
            $draft ? 'RASCUNHO • DEMONSTRAÇÃO' : 'PROPOSTA • DEMONSTRAÇÃO');
    }

    public function renderOrder(array $snapshot): string
    {
        throw_unless(($snapshot['tenant']['id'] ?? null) === app(TenantContext::class)->tenantId() && filled($snapshot['number'] ?? null), InvalidArgumentException::class);

        return $this->renderHtml(view('pdf.work-order-v1', compact('snapshot'))->render(), 'ORDEM DE SERVIÇO • DEMONSTRAÇÃO');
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
