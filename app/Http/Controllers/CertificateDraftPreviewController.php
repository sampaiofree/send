<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Services\Documents\PdfRenderer;
use App\Services\Files\PrivateFiles;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Throwable;

class CertificateDraftPreviewController
{
    public function __invoke(string $tenant, int $certificate, PdfRenderer $renderer, PrivateFiles $files): Response
    {
        $record = Certificate::query()->findOrFail($certificate);
        Gate::authorize('view', $record);
        $revision = $record->workingRevision()->with(['template', 'candidate', 'finalPdf'])->firstOrFail();

        try {
            $bytes = match ($revision->status) {
                'draft' => $renderer->renderCertificateDraft($revision),
                'published' => $files->read(auth()->user(), $revision->finalPdf->identifier)[1],
                default => $files->read(auth()->user(), $revision->candidate->identifier)[1],
            };
        } catch (Throwable $failure) {
            report($failure);

            return response('Não foi possível gerar a prévia. Retorne ao rascunho e tente novamente.', 503)
                ->header('Cache-Control', 'no-store');
        }

        return response($bytes)->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="certificado-demonstracao-'.$record->id.'.pdf"')
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }
}
