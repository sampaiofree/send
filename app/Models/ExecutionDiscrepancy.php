<?php

namespace App\Models;

use App\Enums\ExecutionDiscrepancyKind;
use App\Models\Builders\ExecutionRecordBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ExecutionDiscrepancy extends Model
{
    use BelongsToTenant;

    protected $fillable = ['commercial_addition', 'customer_id', 'work_order_id', 'reference_revision_id', 'planned_item_id', 'execution_item_id', 'kind', 'dedupe_key', 'detected_at', 'detected_by_membership_id', 'description', 'expected_quantity', 'actual_quantity'];

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }

    public function newEloquentBuilder($query): ExecutionRecordBuilder
    {
        return new ExecutionRecordBuilder($query);
    }

    protected function casts(): array
    {
        return ['detected_at' => 'immutable_datetime', 'expected_quantity' => 'decimal:3', 'actual_quantity' => 'decimal:3'];
    }

    public function label(): string
    {
        return ExecutionDiscrepancyKind::tryFrom($this->kind)?->getLabel() ?? ExecutionDiscrepancyKind::Other->getLabel();
    }

    public function plannedItem(): BelongsTo
    {
        return $this->belongsTo(WorkOrderRevisionItem::class, 'planned_item_id');
    }

    public function executionItem(): BelongsTo
    {
        return $this->belongsTo(ServiceExecutionItem::class);
    }

    public function detectedBy(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'detected_by_membership_id');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(DiscrepancyEvent::class, 'discrepancy_id');
    }

    public function affectedItems(): HasMany
    {
        return $this->hasMany(DiscrepancyAffectedItem::class, 'discrepancy_id');
    }

    public function currentResolution(): BelongsTo
    {
        return $this->belongsTo(DiscrepancyEvent::class, 'current_resolution_id');
    }

    public function latestEvent(): HasOne
    {
        return $this->hasOne(DiscrepancyEvent::class, 'discrepancy_id')->latestOfMany();
    }

    public function revisionLinks(): HasMany
    {
        return $this->hasMany(WorkOrderRevisionDiscrepancy::class, 'discrepancy_id');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'in_review' => 'Em avaliação',
            'resolved' => 'Resolvida',
            default => 'Pendente de avaliação',
        };
    }

    public function blocksPublication(): bool
    {
        return $this->blocking_status === 'blocking' || ($this->blocking_status === 'unassessed' && ! $this->commercial_addition);
    }

    public function scopeBlockingPublication($query)
    {
        return $query->where(fn ($q) => $q->where('blocking_status', 'blocking')->orWhere(fn ($pending) => $pending->where('blocking_status', 'unassessed')->where('commercial_addition', false)));
    }

    public function blockingLabel(): string
    {
        if ($this->commercial_addition && $this->blocking_status === 'unassessed') {
            return 'Adicional comercial pendente • sem impedimento documental';
        }

        return match ($this->blocking_status) {
            'non_blocking' => 'Sem impedimento por esta divergência',
            'blocking' => $this->status === 'resolved' ? 'Não publicar' : 'Publicação impedida',
            default => 'Publicação aguarda avaliação',
        };
    }

    public static function impactOptions(): array
    {
        return ['commercial' => 'Comercial', 'technical' => 'Técnico', 'both' => 'Comercial e técnico'];
    }
}
