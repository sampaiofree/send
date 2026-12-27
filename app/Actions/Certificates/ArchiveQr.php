<?php

namespace App\Actions\Certificates;

use App\Models\ArchiveQrReservation;
use App\Models\Certificate;
use App\Models\User;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Documents\QrCode;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final readonly class ArchiveQr
{
    public function __construct(
        private TenantContext $context,
        private AuthorizationTransaction $transaction,
        private QrCode $qr,
    ) {}

    public function reserve(User $actor): ArchiveQrReservation
    {
        return $this->transaction->run(function () use ($actor) {
            Gate::forUser($actor)->authorize('importExisting', Certificate::class);

            // Discard abandoned attempts only. A bound URL is permanent.
            ArchiveQrReservation::query()->whereNull('certificate_revision_id')
                ->where('created_at', '<=', now()->subHours(ArchiveQrReservation::HOURS))->delete();

            $reservation = new ArchiveQrReservation;
            $reservation->membership_id = $this->context->membership()->id;
            $reservation->public_token = (string) Str::uuid();
            $reservation->verification_url = $this->qr->certificateUrl($reservation->public_token, archive: true);
            $reservation->saveOrFail();

            return $reservation;
        });
    }

    public function cancel(User $actor, int $id): void
    {
        $member = $this->context->membership();
        throw_unless($member->user_id === $actor->id, AuthorizationException::class);
        ArchiveQrReservation::query()->whereKey($id)->where('membership_id', $member->id)
            ->whereNull('certificate_revision_id')->delete();
    }
}
