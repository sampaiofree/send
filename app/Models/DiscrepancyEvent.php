<?php

namespace App\Models;

use App\Models\Builders\ExecutionRecordBuilder;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiscrepancyEvent extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['customer_id', 'work_order_id', 'reference_revision_id', 'discrepancy_id', 'actor_membership_id', 'authorization_id', 'evidence_file_id', 'matched_planned_item_id', 'reconciled_revision_id', 'event_type', 'impact', 'scope', 'blocking_status', 'disposition', 'requires_revision', 'requires_commercial_acceptance', 'reason', 'affected_items_snapshot'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'requires_revision' => 'boolean', 'requires_commercial_acceptance' => 'boolean', 'affected_items_snapshot' => 'array'];
    }

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }

    public function newEloquentBuilder($query): ExecutionRecordBuilder
    {
        return new ExecutionRecordBuilder($query);
    }

    public function discrepancy(): BelongsTo
    {
        return $this->belongsTo(ExecutionDiscrepancy::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'actor_membership_id');
    }

    public function authorization(): BelongsTo
    {
        return $this->belongsTo(OperationalAuthorization::class);
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'evidence_file_id');
    }

    public function matchedPlan(): BelongsTo
    {
        return $this->belongsTo(WorkOrderRevisionItem::class, 'matched_planned_item_id');
    }

    public function reconciledRevision(): BelongsTo
    {
        return $this->belongsTo(WorkOrderRevision::class, 'reconciled_revision_id');
    }

    public function label(): string
    {
        return match (true) {
            $this->event_type === 'reopened' => 'Avaliação reaberta',
            $this->disposition === 'revised_order' => 'Resolvida pela revisão da OS',
            $this->requires_revision => 'Encaminhada para revisão da OS',
            $this->disposition === 'accepted_without_revision' => 'Diferença aceita com autorização',
            $this->disposition === 'not_publish' => 'Não publicação definida',
            default => 'Pendência avaliada',
        };
    }

    public function authorizationTiming(string $timezone): ?string
    {
        $date = $this->authorization?->occurred_at?->setTimezone($timezone);
        $item = collect($this->affected_items_snapshot)->firstWhere('id', $this->discrepancy->execution_item_id);
        if (! $date || ! $item) {
            return null;
        }
        if (filled($item['started_at'] ?? null)) {
            return $date->lessThan(CarbonImmutable::parse($item['started_at'])) ? 'Anterior ao início informado' : 'Durante ou após o início informado';
        }
        if (filled($item['performed_on'] ?? null)) {
            return match ($date->toDateString() <=> $item['performed_on']) {
                -1 => 'Data anterior à data do serviço',
                1 => 'Autorização posterior ao serviço',
                default => 'Mesma data do serviço, anterioridade indeterminada',
            };
        }

        return 'Anterioridade indeterminada';
    }
}
