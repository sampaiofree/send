<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Services\Certificates\CertificateReviewReadiness;
use App\Services\Documents\CertificateSheet;
use App\Services\Documents\DocumentHtml;
use App\Services\Files\PrivateFiles;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Throwable;

class CertificateDraftPreviewController
{
    public function __invoke(Request $request, string $tenant, int $certificate, PrivateFiles $files): Response
    {
        $record = Certificate::query()->findOrFail($certificate);
        Gate::authorize('view', $record);
        abort_if($record->origin === 'archive', 404);
        abort_if($request->has('revision') && (! is_string($request->query('revision')) || ! ctype_digit($request->query('revision'))), 404);
        $query = $request->has('revision') ? $record->revisions()->where('revision_no', $request->integer('revision')) : $record->workingRevision();
        $revision = $query->with(['template', 'candidate', 'finalPdf', 'sourcePdf'])->firstOrFail();

        if ($revision->generation_mode === 'imported' && $revision->status === 'draft') {
            abort_if(CertificateReviewReadiness::importIssue($revision) !== null, 404);
        }
        try {
            if ($revision->hasHtmlPreview()) {
                $sheet = CertificateSheet::fromDraft($revision);
                DocumentHtml::assertEmbeddedAssets($sheet->html);

                return response($sheet->html)
                    ->header('Content-Type', 'text/html; charset=UTF-8')
                    ->header('X-Certificate-Draft', $revision->workflowFingerprint())
                    ->header('Content-Security-Policy', "default-src 'none'; img-src data:; font-src data:; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'")
                    ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
            }

            $bytes = match ($revision->status) {
                'draft' => $files->read(auth()->user(), $revision->sourcePdf->identifier)[1],
                'published', 'superseded', 'cancelled' => $files->read(auth()->user(), $revision->finalPdf->identifier)[1],
                default => $files->read(auth()->user(), $revision->candidate->identifier)[1],
            };
        } catch (Throwable $failure) {
            report($failure);

            return response('Não foi possível gerar a prévia. Retorne ao rascunho e tente novamente.', 503)
                ->header('Cache-Control', 'no-store');
        }

        return response($bytes)->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="certificado-previa-'.$record->id.'.pdf"')
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }
}
