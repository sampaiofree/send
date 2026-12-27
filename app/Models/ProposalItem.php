<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProposal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProposalItem extends Model
{
    use BelongsToProposal;

    public const FIELDS = ['service_id', 'asset_type_id', 'asset_id', 'customer_location_id', 'planned_mode', 'description', 'quantity', 'unit_price', 'discount', 'notes', 'technical_instructions'];

    public const PRICING_FIELDS = ['classification_hint', 'suggested_price', 'price_source'];

    protected $fillable = ['needs_completion', 'mode_override', ...self::FIELDS, 'asset_location_hash', 'source_request_item_id', 'customer_id', 'proposal_revision_id', 'line_no', 'line_total', ...self::PRICING_FIELDS];

    public function equipmentLinks(): HasMany
    {
        return $this->hasMany(ServiceItemAsset::class, 'item_id')->where('item_type', static::class)->where('active', true);
    }

    protected function casts(): array
    {
        return ['needs_completion' => 'boolean', 'quantity' => 'decimal:3', 'unit_price' => 'decimal:2', 'suggested_price' => 'decimal:2', 'discount' => 'decimal:2', 'line_total' => 'decimal:2', 'service_snapshot' => 'array'];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function assetType(): BelongsTo
    {
        return $this->belongsTo(AssetType::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(CustomerLocation::class, 'customer_location_id');
    }
}
