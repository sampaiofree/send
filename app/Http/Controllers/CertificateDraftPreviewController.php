<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Services\Documents\PdfRenderer;
use App\Services\Files\PrivateFiles;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Throwable;

class CertificateDraftPreviewController
{
    public function __invoke(Request $request, string $tenant, int $certificate, PdfRenderer $renderer, PrivateFiles $files): Response
    {
        $record = Certificate::query()->findOrFail($certificate);
        Gate::authorize('view', $record);
        abort_if($request->has('revision') && ! preg_match('/^[0-9]+$/D', (string) $request->query('revision')), 404);
        $query = $request->has('revision') ? $record->revisions()->where('revision_no', $request->integer('revision')) : $record->workingRevision();
        $revision = $query->with(['template', 'candidate', 'finalPdf', 'sourcePdf'])->firstOrFail();

        if ($revision->generation_mode === 'imported' && $revision->status === 'draft') {
            abort_unless($revision->sourcePdf && $revision->import_status === 'ready', 404);
        }
        try {
            $bytes = match ($revision->status) {
                'draft' => $revision->generation_mode === 'native' ? $renderer->renderCertificateDraft($revision) : $files->read(auth()->user(), $revision->sourcePdf->identifier)[1],
                'published', 'superseded', 'cancelled' => $files->read(auth()->user(), $revision->finalPdf->identifier)[1],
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
