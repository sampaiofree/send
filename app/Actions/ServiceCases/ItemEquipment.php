<?php

namespace App\Actions\ServiceCases;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\CustomerRequest;
use App\Models\CustomerRequestItem;
use App\Models\ProposalItem;
use App\Models\ProposalRevision;
use App\Models\Service;
use App\Models\ServiceExecutionItem;
use App\Models\ServiceItemAsset;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevision;
use App\Models\WorkOrderRevisionItem;
use App\Services\Executions\PlannedItemProgress;
use App\Services\ServiceCases\EquipmentMode;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Called inside the authorized transaction holding the parent document lock. */
final class ItemEquipment
{
    public static function allowsEquipment(CustomerRequestItem|ProposalItem|WorkOrderRevisionItem $line): bool
    {
        return ! $line->asset_id && (int) $line->quantity > 0 && bccomp((string) $line->quantity, (string) (int) $line->quantity, 3) === 0;
    }

    public static function capacity(CustomerRequestItem|ProposalItem|WorkOrderRevisionItem $line): int
    {
        if (! self::allowsEquipment($line)) {
            return 0;
        }
        if (! $line instanceof WorkOrderRevisionItem || ! $line->planning_snapshot || $line->asset_type_id
            || ($line->planning_snapshot['service']['requires_asset'] ?? false)) {
            return (int) $line->quantity;
        }

        // Optional lines may already have been partly performed without equipment.
        $progress = app(PlannedItemProgress::class);
        if (! $line->relationLoaded('activeDestinations')) {
            $progress->loadDestinations(collect([$line]));
        }
        $withoutEquipment = $line->coveredExecutions()->whereNull('asset_id');

        return (int) $progress->calculate($line, $withoutEquipment)['available'];
    }

    public static function receiptDocument(CustomerRequest|WorkOrder $source): CustomerRequest|ProposalRevision|WorkOrderRevision|null
    {
        if ($source instanceof WorkOrder) {
            return $source->releasedRevision ?? $source->initialRevision;
        }

        $proposals = $source->proposals()->where('proposals.customer_id', $source->customer_id)->limit(2)
            ->get(['proposals.id', 'proposals.tenant_id', 'proposals.current_revision_id']);
        if ($proposals->count() > 1) {
            return null;
        }
        if (! $proposal = $proposals->first()) {
            return $source;
        }

        // Custody needs the revision key, never the commercial terms or totals.
        $revision = $proposal->draftRevision()->first(['id', 'proposal_id']) ?? $proposal->currentRevision()->first(['id', 'proposal_id']);

        return $revision?->setRelation('proposal', $proposal);
    }

    public static function receiptLines(CustomerRequest|WorkOrder $source): Collection
    {
        $document = self::receiptDocument($source);
        if (! $document) {
            return collect();
        }

        // A custody operator needs only the service and allocation, even for a commercial line.
        $fields = match (true) {
            $document instanceof CustomerRequest => ['customer_request_id'],
            $document instanceof ProposalRevision => ['proposal_revision_id', 'line_no'],
            default => ['work_order_revision_id', 'work_order_id', 'line_no', 'lineage_key', 'previous_item_id', 'planning_snapshot'],
        };
        $lines = $document->items()->whereNull('asset_id')->whereNotNull('service_id')->with('equipmentLinks')
            ->get([...$fields, 'id', 'customer_id', 'service_id', 'asset_id', 'asset_type_id', 'quantity', 'planned_mode']);
        $modes = EquipmentMode::lineModes($document, $lines);

        return $lines->reject(fn ($item) => $modes[$item->id] === 'field')
            ->keyBy(fn ($item) => class_basename($item).'-'.$item->id);
    }

    public static function guardRemoval(iterable $items): void
    {
        $items = collect($items);
        if ($items->isNotEmpty() && ServiceItemAsset::where('item_type', $items->first()::class)
            ->whereIn('item_id', $items->pluck('id'))->where('active', true)->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['items' => 'Desvincule os equipamentos antes de remover o serviço.']);
        }
    }

    public static function inherit(Model $item, ?Model $source): void
    {
        if (! $source) {
            return;
        }
        $ids = $source->equipmentLinks->pluck('asset_id');
        if ($ids->isEmpty()) {
            return;
        }
        if ($item->service_id !== $source->service_id || $item->customer_id !== $source->customer_id) {
            throw ValidationException::withMessages(['items' => 'Confira os vínculos do serviço de origem antes de alterar o escopo.']);
        }
        $new = $ids->diff($item->equipmentLinks()->lockForUpdate()->pluck('asset_id'));
        if ($new->isNotEmpty()) {
            // Inheritance is checked against the complete destination plan, not an intermediate row order.
            self::attach($item, $new->values()->all(), class_basename($source).'#'.$source->id, 'items', inherited: true);
        }
    }

    public static function remove(CustomerRequestItem|ProposalItem|WorkOrderRevisionItem $item, array $ids, string $field = 'remove'): void
    {
        $links = $item->equipmentLinks()->whereIn('asset_id', $ids)->lockForUpdate()->get();
        if ($links->count() !== count($ids)) {
            throw ValidationException::withMessages([$field => 'Os vínculos mudaram. Atualize a ficha antes de continuar.']);
        }
        if ($item instanceof WorkOrderRevisionItem && ($links->contains(fn ($link) => str_contains($link->origin, '#'))
            || ServiceExecutionItem::where('work_order_id', $item->work_order_id)->whereIn('asset_id', $ids)->where('service_id', $item->service_id)->exists())) {
            throw ValidationException::withMessages([$field => 'Preserve o equipamento aprovado ou já usado na execução.']);
        }
        foreach ($links as $link) {
            $link->update(['active' => null, 'removed_at' => now(), 'removed_by' => app(TenantContext::class)->actor()->id]);
        }
        $item->unsetRelation('equipmentLinks');
    }

    public static function add(CustomerRequestItem|ProposalItem|WorkOrderRevisionItem $item, array $ids = [], string $origin = 'planning', string $field = 'items'): void
    {
        self::attach($item, $ids, $origin, $field, inherited: false);
    }

    private static function attach(CustomerRequestItem|ProposalItem|WorkOrderRevisionItem $item, array $ids, string $origin, string $field, bool $inherited): void
    {
        if (! $ids && ! $item->wasChanged(['asset_id', 'asset_type_id', 'service_id', 'quantity'])) {
            return;
        }
        $current = $item->equipmentLinks()->lockForUpdate()->pluck('asset_id');
        if (! $ids && $current->isEmpty()) {
            return;
        }
        if ($current->isNotEmpty() && $item->wasChanged('service_id')) {
            throw ValidationException::withMessages([$field => 'Desvincule os equipamentos antes de trocar o serviço.']);
        }
        $all = $current->concat($ids);
        if ($all->count() > self::capacity($item) || $all->unique()->count() !== $all->count()) {
            throw ValidationException::withMessages([$field => 'Confira a quantidade contratada e os vínculos existentes. Remova duplicidades ou desvincule antes de reduzir.']);
        }
        if ($item instanceof WorkOrderRevisionItem && $ids && WorkOrderRevisionItem::where('work_order_revision_id', $item->work_order_revision_id)
            ->whereKeyNot($item->id)->where('service_id', $item->service_id)
            ->where(fn ($query) => $query->whereIn('asset_id', $ids)->orWhereHas('equipmentLinks', fn ($links) => $links->whereIn('asset_id', $ids)))
            ->lockForUpdate()->exists()) {
            throw ValidationException::withMessages([$field => 'Este equipamento já está vinculado ao mesmo serviço em outra linha da OS.']);
        }
        $service = Service::with('assetTypeLinks')->where('active', true)->lockForUpdate()->find($item->service_id);
        $assets = Asset::where('customer_id', $item->customer_id)->where('status', AssetStatus::Active)->whereKey($all->all())->lockForUpdate()->get();
        if (! $service || $assets->count() !== $all->count() || $assets->contains(fn ($asset) => ($item->asset_type_id && $item->asset_type_id !== $asset->asset_type_id) || ! $service->acceptsAssetType($asset->asset_type_id))) {
            throw ValidationException::withMessages([$field => 'Confira o cliente, o tipo e a compatibilidade dos equipamentos vinculados.']);
        }
        if ($ids && ! $inherited) {
            EquipmentMode::assertLink($item, $ids, $field);
        }
        $item->unsetRelation('equipmentLinks');
        foreach ($ids as $id) {
            ServiceItemAsset::create(['item_type' => $item::class, 'item_id' => $item->id, 'asset_id' => $id, 'customer_id' => $item->customer_id,
                'created_by' => app(TenantContext::class)->actor()->id, 'created_at' => now(), 'origin' => $origin]);
        }
    }
}
