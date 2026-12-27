<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkOrderPlan;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

class WorkOrderRevisionItem extends Model
{
    use BelongsToWorkOrderPlan;

    public const FIELDS = ['service_id', 'asset_type_id', 'asset_id', 'customer_location_id', 'location_kind', 'location_name', 'quantity', 'planned_mode', 'description', 'notes'];

    // The commercial acceptance supplies instructions. ResolvePlanning only accepts FIELDS from the form.
    public const PLANNING_FIELDS = [...self::FIELDS, 'technical_instructions'];

    protected $fillable = ['mode_override', ...self::PLANNING_FIELDS, 'customer_id', 'work_order_id', 'work_order_revision_id', 'line_no', 'classification_hint', 'lineage_key', 'previous_item_id', 'source_proposal_item_id'];

    public function planningData(): array
    {
        // Keep the original shape for drafts and previews without instructions.
        $fields = $this->technical_instructions === null ? self::FIELDS : self::PLANNING_FIELDS;

        return $this->only([...$fields, 'id']);
    }

    public function executionItems(): HasMany
    {
        return $this->hasMany(ServiceExecutionItem::class, 'planned_item_id');
    }

    public function latestExecutionItem(): HasOne
    {
        return $this->hasOne(ServiceExecutionItem::class, 'planned_item_id')->latestOfMany();
    }

    public function carriedExecutions(): BelongsToMany
    {
        return $this->belongsToMany(ServiceExecutionItem::class, 'work_order_revision_execution_links', 'planned_item_id', 'execution_item_id')->wherePivot('tenant_id', app(TenantContext::class)->tenantId());
    }

    public function coveredExecutions(): Collection
    {
        return $this->executionItems->concat($this->carriedExecutions)->unique('id')->values();
    }

    public function equipmentLinks(): HasMany
    {
        return $this->hasMany(ServiceItemAsset::class, 'item_id')->where('item_type', static::class)->where('active', true);
    }

    public function requiresEquipment(): bool
    {
        return $this->asset_id || $this->asset_type_id || ($this->planning_snapshot['service']['requires_asset'] ?? false)
            || ($this->exists && $this->equipmentLinks->isNotEmpty());
    }

    protected function casts(): array
    {
        return ['planning_snapshot' => 'array', 'quantity' => 'decimal:3'];
    }
}
