<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ArchiveQrReservation extends Model
{
    use BelongsToTenant;

    public const int HOURS = 24;

    public function revision(): BelongsTo
    {
        return $this->belongsTo(CertificateRevision::class, 'certificate_revision_id');
    }
}
