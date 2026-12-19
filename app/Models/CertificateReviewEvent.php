<?php

namespace App\Models;

use App\Models\Builders\ExecutionRecordBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CertificateReviewEvent extends Model
{
    use BelongsToTenant;

    public const CREATED_AT = null;

    public const UPDATED_AT = null;

    protected $fillable = ['customer_id', 'certificate_revision_id', 'candidate_file_id', 'actor_membership_id', 'technical_authorization_id', 'event_type', 'content_hash', 'pdf_sha256', 'content_snapshot', 'authorization_snapshot', 'reason', 'occurred_at'];

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime', 'content_snapshot' => 'array', 'authorization_snapshot' => 'array'];
    }

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }

    public function newEloquentBuilder($query): ExecutionRecordBuilder
    {
        return new ExecutionRecordBuilder($query);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'actor_membership_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'candidate_file_id');
    }
}
