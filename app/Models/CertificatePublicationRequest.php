<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CertificatePublicationRequest extends Model
{
    use BelongsToTenant;

    protected $fillable = ['portal_options', 'customer_id', 'certificate_revision_id', 'candidate_file_id', 'approved_event_id', 'requested_by_membership_id', 'request_key', 'status', 'failure_message', 'completed_at'];

    protected function casts(): array
    {
        return ['portal_options' => 'array', 'completed_at' => 'immutable_datetime'];
    }

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }

    public function isProcessing(): bool
    {
        return $this->status === 'queued'
            && $this->updated_at->greaterThan(now()->subSeconds((int) config('queue.connections.redis.retry_after', 90)));
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(CertificateRevision::class, 'certificate_revision_id');
    }
}
