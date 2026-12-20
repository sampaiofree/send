<?php

namespace App\Http\Controllers;

use App\Services\Proposals\SharedProposalPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

final class SharedProposalController
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow, noarchive', 'X-Content-Type-Options' => 'nosniff'];

    public static function unavailable(int $status = 404, array $headers = []): Response
    {
        return response('Este link está indisponível', $status, self::HEADERS + ['Content-Type' => 'text/plain; charset=UTF-8'] + $headers);
    }

    public function __invoke(Request $request, #[\SensitiveParameter] string $token, SharedProposalPdf $pdf): Response
    {
        try {
            abort_unless($request->getSchemeAndHttpHost() === SharedProposalPdf::origin(), 404);

            return response($pdf->open($token), 200, self::HEADERS + ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="proposta.pdf"']);
        } catch (Throwable) {
            return self::unavailable();
        }
    }
}
