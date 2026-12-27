<?php

namespace App\Models;

use App\Enums\CertificateStatus;
use App\Models\Builders\CertificateRevisionBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CertificateRevision extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'certificate_id', 'customer_id', 'execution_item_id', 'revision_no', 'status', 'generation_mode', 'classification',
        'template_version_id', 'technical_record_id', 'base_revision_id', 'change_reason', 'issuer_snapshot', 'customer_snapshot', 'asset_snapshot', 'service_snapshot',
        'technical_snapshot', 'performed_on', 'issue_date', 'next_due_date', 'due_date_source', 'recurrence_value', 'recurrence_unit',
        'due_date_notes', 'content_hash', 'created_by_membership_id', 'drafter_membership_id',
    ];

    protected function casts(): array
    {
        return [
            'issuer_snapshot' => 'array', 'customer_snapshot' => 'array', 'asset_snapshot' => 'array', 'service_snapshot' => 'array',
            'technical_snapshot' => 'array', 'performed_on' => 'immutable_date', 'issue_date' => 'immutable_date',
            'next_due_date' => 'immutable_date', 'published_at' => 'immutable_datetime', 'revision_no' => 'integer', 'recurrence_value' => 'integer',
            'archive_next_due_date' => 'immutable_date',
        ];
    }

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }

    public function newEloquentBuilder($query): CertificateRevisionBuilder
    {
        return new CertificateRevisionBuilder($query);
    }

    public function drafter(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'drafter_membership_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'created_by_membership_id');
    }

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(Certificate::class);
    }

    public function reviewEvents(): HasMany
    {
        return $this->hasMany(CertificateReviewEvent::class);
    }

    public function latestReturn(): HasOne
    {
        return $this->reviewEvents()->one()->ofMany(['id' => 'max'], fn ($query) => $query->where('event_type', 'returned'));
    }

    public function files(): HasMany
    {
        return $this->hasMany(CertificateRevisionFile::class);
    }

    public function archiveQr(): HasOne
    {
        return $this->hasOne(ArchiveQrReservation::class);
    }

    public function sourcePdf(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'source_pdf_file_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'candidate_file_id');
    }

    public function finalPdf(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'final_pdf_file_id');
    }

    public function publicationRequests(): HasMany
    {
        return $this->hasMany(CertificatePublicationRequest::class);
    }

    public function checkedEvent(): BelongsTo
    {
        return $this->belongsTo(CertificateReviewEvent::class, 'checked_event_id');
    }

    public function approvedEvent(): BelongsTo
    {
        return $this->belongsTo(CertificateReviewEvent::class, 'approved_event_id');
    }

    public function draftFingerprint(): string
    {
        // Legacy callers use the content hash until the first change of responsibility.
        return $this->assignment_version ? hash('sha256', $this->content_hash.'|'.$this->assignment_version) : $this->content_hash;
    }

    public function workflowFingerprint(): string
    {
        return hash('sha256', json_encode([$this->draftFingerprint(), $this->status, $this->candidate_file_id, $this->checked_event_id, $this->approved_event_id, $this->updated_at?->format('Y-m-d H:i:s.u')], JSON_THROW_ON_ERROR));
    }

    public function hasHtmlPreview(): bool
    {
        return $this->generation_mode === 'native' && $this->status === 'draft';
    }

    public function statusLabel(): string
    {
        return CertificateStatus::from($this->status)->label($this->checked_event_id !== null);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplateVersion::class, 'template_version_id');
    }
}
