<?php

namespace App\Models;

use App\Models\Builders\ExecutionRecordBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProposalDecision extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['customer_id', 'proposal_id', 'proposal_revision_id', 'decision', 'decided_at', 'method', 'authorized_by_name', 'reference', 'notes', 'evidence_file_id', 'recorded_by_membership_id', 'content_hash', 'pdf_sha256'];

    protected function casts(): array
    {
        return ['decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }

    public function newEloquentBuilder($query): ExecutionRecordBuilder
    {
        return new ExecutionRecordBuilder($query);
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(ProposalRevision::class, 'proposal_revision_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'recorded_by_membership_id');
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'evidence_file_id');
    }
}
