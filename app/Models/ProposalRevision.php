<?php

namespace App\Models;

use App\Enums\ProposalModelType;
use App\Models\Concerns\BelongsToProposal;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ProposalRevision extends Model
{
    use BelongsToProposal;

    public const FIELDS = ['model_type', 'customer_contact_id', 'customer_location_id', 'issue_date', 'valid_until', 'reviewer_name', 'purchase_order_reference', 'payment_terms', 'delivery_terms', 'freight_terms', 'billing_instructions', 'technical_scope', 'general_conditions', 'supplier_responsibilities', 'customer_responsibilities', 'commercial_conditions', 'notes'];

    protected $fillable = ['default_mode', ...self::FIELDS, 'customer_id', 'proposal_id', 'created_by_membership_id', 'revision_no', 'base_revision_id', 'change_reason', 'subtotal', 'discount_total', 'grand_total'];

    protected function casts(): array
    {
        return ['model_type' => ProposalModelType::class, 'issue_date' => 'immutable_date', 'valid_until' => 'immutable_date', 'subtotal' => 'decimal:2', 'discount_total' => 'decimal:2', 'grand_total' => 'decimal:2', 'snapshot' => 'array', 'formalized_at' => 'immutable_datetime'];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function decision(): HasOne
    {
        return $this->hasOne(ProposalDecision::class);
    }

    public function displayStatus(): string
    {
        if ($this->status === 'awaiting_approval' && $this->valid_until?->toDateString() < now(app(TenantContext::class)->tenant()->timezone)->toDateString()) {
            return 'expired';
        }

        return $this->status;
    }

    public function statusLabel(): string
    {
        return match ($this->displayStatus()) {
            'draft' => 'Rascunho',
            'awaiting_approval' => 'Aguardando aprovação',
            'approved' => 'Aprovada',
            'rejected' => 'Recusada',
            'expired' => 'Vencida',
        };
    }

    public function statusColor(): string
    {
        return match ($this->displayStatus()) {
            'draft', 'expired' => 'warning',
            'approved' => 'success',
            'rejected' => 'danger',
            default => 'info',
        };
    }

    public function pdfFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'pdf_file_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'created_by_membership_id');
    }

    public function formalizer(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'formalized_by_membership_id');
    }

    public function displayNumber(): string
    {
        return str_pad((string) $this->revision_no, 2, '0', STR_PAD_LEFT);
    }

    public function responsibilityWarning(): ?string
    {
        if ($this->status !== 'draft') {
            return null;
        }

        $automatic = ProposalModelType::forResponsibilities($this->supplier_responsibilities, $this->customer_responsibilities);
        if ($this->model_type === $automatic) {
            return null;
        }

        return "O rascunho foi salvo como “{$this->model_type->pdfTitle()}”. Com os textos salvos, o título automático é “{$automatic->pdfTitle()}”. Confira as responsabilidades e salve o rascunho antes de gerar a prévia ou emitir.";
    }

    public function locationWarning(): ?string
    {
        if ($this->status !== 'draft') {
            return null;
        }

        // Drafts saved under the previous asset-based rule need an explicit review.
        $changed = $this->items->filter(fn (ProposalItem $item) => $item->asset_location_hash !== null
            || ($item->planned_mode === 'laboratory' && $item->customer_location_id !== null));

        return $changed->isEmpty() ? null : 'O local do serviço agora é independente do cadastro do equipamento. Confira os itens '.$changed->pluck('line_no')->join(', ', ' e ').' e salve o rascunho antes de gerar a prévia ou emitir.';
    }

    public function hasPendingPrices(): bool
    {
        return $this->status === 'draft' && ($this->unpriced_items_exists ?? $this->items->containsStrict('unit_price', null));
    }

    public function hasIncompleteItems(): bool
    {
        return $this->status === 'draft' && $this->items->contains('needs_completion', true);
    }

    public function reviewWarning(): ?string
    {
        if ($this->hasIncompleteItems()) {
            $lines = $this->items->where('needs_completion', true)->pluck('line_no')->join(', ');

            return "Complete os itens importados em Equipamentos e serviços antes de gerar a proposta. Itens pendentes: $lines.";
        }

        return $this->responsibilityWarning() ?? $this->locationWarning() ?? ($this->status === 'draft' ? $this->classificationWarning() : null);
    }

    private function classificationWarning(): ?string
    {
        $unclassified = $this->items->filter(fn ($item) => blank($item->classification_hint));
        if ($unclassified->isNotEmpty()) {
            return 'Defina a classificação prevista antes de emitir a proposta. Itens a confirmar: '.$unclassified->pluck('line_no')->join(', ').'.';
        }

        $exempt = $this->items->where('classification_hint', 'not_applicable');
        if ($exempt->isNotEmpty()) {
            $blocked = Service::query()->whereKey($exempt->pluck('service_id')->all())->where('requires_document', true)
                ->whereDoesntHave('documentDefaults', fn ($query) => $query->where('classification', 'not_applicable')->where('document_kind', 'report'))
                ->pluck('id');
            if ($item = $exempt->whereIn('service_id', $blocked)->first()) {
                return "Item {$item->line_no}: selecione Acreditado ou Não acreditado para o serviço que exige certificado.";
            }
        }

        return null;
    }

    public function fingerprint(): string
    {
        $data = [$this->id, $this->customer_id, $this->change_reason, $this->formData(), $this->only('subtotal', 'discount_total', 'grand_total')];
        if ($this->items->contains(fn ($item) => $item->asset_location_hash !== null)) {
            $data[] = $this->items->pluck('asset_location_hash');
        }

        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(CustomerContact::class, 'customer_contact_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(CustomerLocation::class, 'customer_location_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProposalItem::class)->orderBy('line_no');
    }

    public static function snapshotTerms(array $snapshot): array
    {
        // Older revisions stored general conditions with the issuer.
        return $snapshot['terms'] + ['general_conditions' => $snapshot['issuer']['conditions'] ?? null];
    }

    public function formData(): array
    {
        return array_replace($this->only([...self::FIELDS, 'default_mode']), [
            'model_type' => $this->model_type->value,
            'general_conditions' => $this->snapshot ? self::snapshotTerms($this->snapshot)['general_conditions'] : $this->general_conditions,
            'issue_date' => $this->issue_date?->toDateString(),
            'valid_until' => $this->valid_until?->toDateString(),
            'items' => $this->items->map(fn ($item) => $item->only([...ProposalItem::FIELDS, ...ProposalItem::PRICING_FIELDS, 'mode_override', 'id']))->all(),
        ]);
    }
}
