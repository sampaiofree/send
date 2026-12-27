<?php

namespace App\Http\Controllers;

use App\Models\ArchiveQrReservation;
use App\Models\Certificate;
use App\Services\Documents\QrCode;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class ArchiveQrController
{
    public function __invoke(string $tenant, int $reservation, QrCode $qr, TenantContext $context): Response
    {
        $record = ArchiveQrReservation::query()->findOrFail($reservation);
        if ($record->certificate_revision_id === null) {
            abort_unless($record->membership_id === $context->membership()->id
                && $record->created_at->gt(now()->subHours(ArchiveQrReservation::HOURS)), 404);
            Gate::authorize('importExisting', Certificate::class);
        } else {
            $revision = $record->revision()->where('origin', 'archive')->whereIn('status', ['published', 'superseded'])->firstOrFail();
            Gate::authorize('view', $revision->certificate);
        }

        return response($qr->encode($record->verification_url))->header('Content-Type', 'image/png')
            ->header('Content-Disposition', 'attachment; filename="qr-acervo-'.$record->id.'.png"')
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }
}
