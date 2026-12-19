<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Services\Documents\QrCode;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CertificateQrController
{
    public function __invoke(string $tenant, int $certificate, QrCode $qr): Response
    {
        $record = Certificate::query()->findOrFail($certificate);
        Gate::authorize('submit', $record);
        $revision = $record->draft()->firstOrFail();
        abort_unless($revision->public_token && $revision->verification_url && $record->number, 404);

        return response($qr->encode($revision->verification_url))->header('Content-Type', 'image/png')
            ->header('Content-Disposition', 'attachment; filename="qr-'.$record->id.'-rev-'.$revision->revision_no.'.png"')
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }
}
