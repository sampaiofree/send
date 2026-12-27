<?php

namespace App\Models;

use App\Enums\ExecutionItemStatus;
use App\Models\Builders\ExecutionRecordBuilder;
use App\Models\Concerns\BelongsToTenant;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ServiceExecutionItem extends Model
{
    use BelongsToTenant;

    protected $fillable = ['owns_equipment_link', 'customer_id', 'work_order_id', 'service_execution_id', 'reference_work_order_revision_id', 'planned_item_id', 'asset_id', 'service_id', 'responsible_membership_id', 'repeated_from_item_id', 'quantity', 'status', 'classification', 'requires_document', 'requires_technical_approval', 'performed_on', 'started_at', 'ended_at', 'asset_snapshot', 'service_snapshot', 'location_snapshot', 'non_execution_reason', 'notes', 'current_technical_record_id', 'created_by_membership_id', 'registration_key'];

    public function latestCorrectionRequest(): HasOne
    {
        return $this->hasOne(ActivityLog::class, 'subject_id')
            ->ofMany(['id' => 'max'], fn ($log) => $log->where([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'action' => 'execution.correction_requested',
                'subject_type' => 'service_execution_item',
            ]));
    }

    public function technicalCorrectionReason(): ?string
    {
        $request = $this->relationLoaded('latestCorrectionRequest')
            ? $this->latestCorrectionRequest : $this->latestCorrectionRequest()->first();

        return $request && $request->customer_id === $this->customer_id
            && $request->after_data['technical_record_id'] === $this->current_technical_record_id
            ? $request->after_data['reason'] : null;
    }

    protected function casts(): array
    {
        return ['queued' => 'boolean', 'status' => ExecutionItemStatus::class, 'quantity' => 'decimal:3', 'requires_document' => 'boolean', 'requires_technical_approval' => 'boolean', 'performed_on' => 'immutable_date', 'started_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime', 'asset_snapshot' => 'array', 'service_snapshot' => 'array', 'location_snapshot' => 'array'];
    }

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }

    public function newEloquentBuilder($query): ExecutionRecordBuilder
    {
        return new ExecutionRecordBuilder($query);
    }

    public function execution(): BelongsTo
    {
        return $this->belongsTo(ServiceExecution::class, 'service_execution_id');
    }

    public function plannedItem(): BelongsTo
    {
        return $this->belongsTo(WorkOrderRevisionItem::class, 'planned_item_id');
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'responsible_membership_id');
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'created_by_membership_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function dueRecords(): HasMany
    {
        return $this->hasMany(ServiceDueRecord::class, 'execution_item_id');
    }

    public function confirmedDueRecord(): ?ServiceDueRecord
    {
        if ($this->status !== ExecutionItemStatus::Performed || ! $this->asset_id) {
            return null;
        }
        if (! $this->requires_document) {
            return $this->current_technical_record_id
                ? $this->dueRecords->firstWhere('technical_record_id', $this->current_technical_record_id)
                : null;
        }
        $records = $this->dueRecords->filter(fn (ServiceDueRecord $record) => $record->revision?->status === 'published'
            && $record->revision->certificate->current_published_revision_id === $record->certificate_revision_id);

        return $records->count() === 1 ? $records->first() : null;
    }

    public function documentDispositions(): HasMany
    {
        return $this->hasMany(DocumentDisposition::class, 'execution_item_id');
    }

    public function activeDocumentDispositions(): HasMany
    {
        return $this->documentDispositions()->active();
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class, 'execution_item_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function currentTechnicalRecord(): BelongsTo
    {
        return $this->belongsTo(TechnicalRecord::class, 'current_technical_record_id');
    }

    public function technicalRecords(): HasMany
    {
        return $this->hasMany(TechnicalRecord::class, 'execution_item_id');
    }

    public function discrepancies(): HasMany
    {
        return $this->hasMany(ExecutionDiscrepancy::class, 'execution_item_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ExecutionAttachment::class, 'execution_item_id');
    }
}
