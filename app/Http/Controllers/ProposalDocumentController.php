<?php

namespace App\Http\Controllers;

use App\Actions\Proposals\IssueProposalRevision;
use App\Models\Proposal;
use App\Services\Files\PrivateFiles;
use App\Services\Proposals\ProposalSnapshot;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ProposalDocumentController
{
    public function __invoke(string $tenant, int $proposal, int $revision, IssueProposalRevision $issue, PrivateFiles $files): Response
    {
        $record = Proposal::query()->findOrFail($proposal);
        Gate::authorize('view', $record);
        $version = $record->revisions()->with('pdfFile')->findOrFail($revision);
        if ($warning = $version->reviewWarning()) {
            return response($warning, 409)->header('Content-Type', 'text/plain; charset=UTF-8')->header('Cache-Control', 'private, no-store');
        }
        try {
            if ($version->status === 'draft') {
                $bytes = $issue->preview(auth()->user(), $record, $revision);
                Gate::authorize('view', $record);
            } else {
                abort_unless($version->pdfFile && $version->snapshot && $version->content_hash
                    && hash_equals($version->content_hash, ProposalSnapshot::hash($version->snapshot)), 409, 'Integridade da revisão não confirmada.');
                $bytes = $files->read(auth()->user(), $version->pdfFile->identifier)[1];
            }
        } catch (AuthorizationException|ModelNotFoundException|HttpExceptionInterface $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            report($failure);

            return response('Não foi possível abrir o PDF da proposta. Confira o rascunho e tente novamente.', 503)->header('Cache-Control', 'no-store');
        }

        return response($bytes)->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="proposta-revisao-'.$version->displayNumber().'.pdf"')
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff')->header('X-Robots-Tag', 'noindex');
    }
}
