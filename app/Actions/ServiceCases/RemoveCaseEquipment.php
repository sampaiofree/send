<?php

namespace App\Actions\ServiceCases;

use App\Models\Asset;
use App\Models\CustomerRequest;
use App\Models\CustomerRequestItem;
use App\Models\ProposalItem;
use App\Models\ServiceCase;
use App\Models\ServiceCaseAsset;
use App\Models\User;
use App\Models\WorkOrderRevisionItem;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final readonly class RemoveCaseEquipment
{
    private const CHANGED = 'Os vínculos do equipamento mudaram. Atualize a ficha e confira os serviços antes de remover.';

    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit) {}

    /** @return array{blocked: ?string, count: int, fingerprint: string} */
    public function preview(User $actor, ServiceCase $case, int $assetId): array
    {
        return Arr::only($this->plan($actor, $case, $assetId, false), ['blocked', 'count', 'fingerprint']);
    }

    public function execute(User $actor, ServiceCase $case, int $assetId, string $fingerprint): void
    {
        $this->transaction->run(function () use ($actor, $case, $assetId, $fingerprint) {
            $plan = $this->plan($actor, $case, $assetId, true);
            if ($plan['blocked'] || ! hash_equals($plan['fingerprint'], $fingerprint)) {
                throw ValidationException::withMessages(['equipment' => $plan['blocked'] ?? self::CHANGED]);
            }
            $before = ['asset_id' => $assetId, 'asset_code' => $plan['asset_code'], 'identification_id' => $plan['identification_id'],
                'item_type' => $plan['items']->first()?->getTable(), 'items' => []];
            foreach ($plan['items'] as $item) {
                $link = $item->equipmentLinks->first();
                $before['items'][] = ['item_id' => $item->id, 'service_id' => $item->service_id, 'link_id' => $link?->id];
                if ($link) {
                    ItemEquipment::remove($item, [$assetId], 'equipment');
                }
                if ($item->asset_id === $assetId) {
                    $this->clearSelection($item);
                }
            }
            if ($plan['items']->isNotEmpty() && $plan['source'] instanceof CustomerRequest) {
                $plan['source']->version++;
                $plan['source']->save();
            }
            if ($plan['identification_id']) {
                // Only close the current identification. A later addition creates its own historical row.
                $updated = ServiceCaseAsset::query()->active()->whereKey($plan['identification_id'])->toBase()->update([
                    'removed_at' => now('UTC')->format('Y-m-d H:i:s.u'),
                    'removed_by_membership_id' => $this->context->membership()->id,
                ]);
                if ($updated !== 1) {
                    throw ValidationException::withMessages(['equipment' => self::CHANGED]);
                }
            }
            $this->audit->current($actor, 'service_case.equipment_removed', 'service_case', $case->id,
                before: $before, customerId: $plan['customer_id']);
        });
    }

    private function clearSelection(CustomerRequestItem|ProposalItem $item): void
    {
        // Service instructions, commercial terms and the requested location belong to the line.
        $item->asset_id = null;
        if ($item instanceof CustomerRequestItem) {
            $item->asset_type_version_id = null;
            $item->equipment_label = null;
            $item->equipment_data = null;
            $item->tag = null;
        } else {
            // The proposal retains its planned type even when the individual unit is withdrawn.
            $item->asset_location_hash = null;
        }
        $item->save();
    }

    private function blocked(string $message): array
    {
        return ['blocked' => $message, 'count' => 0, 'fingerprint' => ''];
    }

    /** Rebuild the impact under the same tenant lock used by receipt, allocation and execution. */
    private function plan(User $actor, ServiceCase $record, int $assetId, bool $lock): array
    {
        throw_unless($actor->can('view', $record), AuthorizationException::class);
        $case = ServiceCase::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($record->id);
        if (! $case->allowsChanges()) {
            return $this->blocked('Este atendimento foi encerrado.');
        }
        throw_unless(IdentifyCaseEquipment::allowed($actor, $case), AuthorizationException::class);
        $asset = Asset::query()->where('customer_id', $case->customer_id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->find($assetId, ['id', 'internal_code', 'updated_at']);
        throw_unless($asset, AuthorizationException::class);

        $source = $case->workOrder ?? $case->proposal ?? $case->customerRequest;
        $custody = $case->workOrder ?? $case->customerRequest;
        if ($custody?->custodyEvents()->where('asset_id', $assetId)->exists()) {
            return $this->blocked('Este equipamento já teve recebimento registrado no atendimento. O histórico é preservado mesmo após a devolução.');
        }

        $linked = fn ($query) => $query->where('asset_id', $assetId)
            ->orWhereHas('equipmentLinks', fn ($links) => $links->where('asset_id', $assetId));
        // Certificates of this case originate in executions, including work done in the field.
        if ($case->workOrder?->executionItems()->where('asset_id', $assetId)->exists()) {
            return $this->blocked('O equipamento já foi utilizado em uma execução deste atendimento.');
        }
        if ($case->proposal && $case->proposal->revisions()->where('status', 'approved')
            ->whereHas('items', fn ($items) => $items->where($linked))->exists()) {
            return $this->blocked('O equipamento consta em uma proposta aprovada.');
        }
        if ($case->work_order_id && WorkOrderRevisionItem::where('work_order_id', $case->work_order_id)->where($linked)->exists()) {
            return $this->blocked('O equipamento está vinculado à ordem de serviço. Confira o planejamento da OS.');
        }
        if ($case->work_order_id && $case->proposal?->revisions()->whereIn('status', ['draft', 'awaiting_approval'])
            ->whereHas('items', fn ($items) => $items->where($linked))->exists()) {
            return $this->blocked('Confira o vínculo na revisão da proposta antes de remover o equipamento do atendimento.');
        }

        $identification = ServiceCaseAsset::query()->active()->where('service_case_id', $case->id)->where('asset_id', $assetId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        // The original submitted request remains frozen once the proposal becomes the working document.
        $document = $case->work_order_id ? null : ($case->proposal_id
            ? ($case->proposal->draftRevision ?? $case->proposal->currentRevision)
            : $case->customerRequest);
        $selection = $document instanceof CustomerRequest
            ? ['asset_type_version_id', 'equipment_label', 'equipment_data', 'tag']
            : ['proposal_revision_id', 'asset_location_hash', 'updated_at'];
        $items = $document?->items()->where('customer_id', $case->customer_id)->where($linked)
            ->with(['equipmentLinks' => fn ($links) => $links->where('asset_id', $assetId)])
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get(['id', 'tenant_id', 'service_id', 'asset_id', ...$selection]) ?? collect();
        if (! $identification && $items->isEmpty()) {
            return $this->blocked(self::CHANGED);
        }
        if ($items->isNotEmpty() && ! $actor->can('update', $source)) {
            return $this->blocked('A remoção de um equipamento vinculado a serviços exige um rascunho e permissão para editá-lo.');
        }

        $fingerprint = hash('sha256', json_encode([
            $case->id, $assetId, $asset->getRawOriginal('updated_at'), $identification?->id,
            $case->customer_request_id, $case->proposal_id, $case->work_order_id, $document?->id,
            $document instanceof CustomerRequest ? $document->version : null,
            $items->map(fn ($item) => [$item->getAttributes(), $item->equipmentLinks->modelKeys()]),
        ], JSON_THROW_ON_ERROR));

        return [
            'blocked' => null, 'count' => $items->count(), 'fingerprint' => $fingerprint,
            'source' => $source, 'items' => $items, 'identification_id' => $identification?->id,
            'customer_id' => $case->customer_id, 'asset_code' => $asset->internal_code,
        ];
    }
}
