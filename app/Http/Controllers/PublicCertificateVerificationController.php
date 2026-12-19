<?php

namespace App\Http\Controllers;

use App\Services\Certificates\PublicCertificateVerification;
use Illuminate\Http\Response;
use stdClass;
use Throwable;

final class PublicCertificateVerificationController
{
    public function __invoke(string $token, PublicCertificateVerification $verification): Response
    {
        try {
            $certificate = $verification->find($token);
        } catch (Throwable $failure) {
            report($failure);

            return self::render(null, 503);
        }

        return self::render($certificate, $certificate ? 200 : 404);
    }

    public static function render(?stdClass $certificate, int $status, array $headers = []): Response
    {
        return response()->view('public.certificate-verification', compact('certificate', 'status'), $status, $headers + [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
