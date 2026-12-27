<?php

namespace App\Actions\Executions;

use App\Actions\ServiceCases\ItemEquipment;
use App\Enums\ExecutionItemStatus;
use App\Models\Asset;
use App\Models\ServiceExecutionItem;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Locations\AssetLocation;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class ManageExecutionItem
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit) {}

    private function simultaneous(int $assetId, ?int $exceptItemId): array
    {
        return ServiceExecutionItem::where('asset_id', $assetId)->where('status', 'in_progress')
            ->when($exceptItemId, fn ($q) => $q->whereKeyNot($exceptItemId))
            ->orderBy('id')->pluck('assignment_version', 'id')->all();
    }

    public function conflicts(int $assetId, ?int $exceptItemId = null): ?string
    {
        $items = $this->simultaneous($assetId, $exceptItemId);

        return $items ? hash_hmac('sha256', json_encode([$assetId, $items], JSON_THROW_ON_ERROR), config('app.key')) : null;
    }

    public function confirm(int $assetId, array $input, ?int $exceptItemId = null): array
    {
        $hash = $this->conflicts($assetId, $exceptItemId);
        if ($hash && $hash !== ($input['confirmed_conflicts'] ?? null)) {
            throw ValidationException::withMessages(['confirmed_conflicts' => 'Há outro trabalho ativo neste equipamento. Confira os serviços e confirme para prosseguir.']);
        }

        return $hash ? array_keys($this->simultaneous($assetId, $exceptItemId)) : [];
    }

    public function run(User $actor, ServiceExecutionItem $item, string $fingerprint, string $action, array $input = []): ServiceExecutionItem
    {
        return $this->transaction->run(function () use ($actor, $item, $fingerprint, $action, $input) {
            $order = WorkOrder::lockForUpdate()->findOrFail($item->work_order_id);
            $item = $order->executionItems()->lockForUpdate()->findOrFail($item->id);
            Gate::forUser($actor)->authorize('view', $item);
            if (! hash_equals(app(RecordExecutionItem::class)->fingerprint($item), $fingerprint)) {
                throw ValidationException::withMessages(['status' => 'O responsável mudou. Atualize a ficha para consultar a versão atual.']);
            }
            Gate::forUser($actor)->authorize(in_array($action, ['claim', 'reclaim'], true) ? $action : 'record', $item);
            abort_unless($item->status === ExecutionItemStatus::InProgress && in_array($action, ['claim', 'release', 'reclaim', 'cancel', 'change_asset'], true), 403);
            Validator::make($input, ['reason' => [in_array($action, ['reclaim', 'cancel'], true) ? 'required' : 'nullable', 'string', 'max:10000']])->validate();
            $fields = ['status', 'queued', 'responsible_membership_id', 'asset_id', 'assignment_version'];
            $before = $item->only($fields);
            $conflicts = [];
            if ($action === 'claim') {
                if ($item->asset_id) {
                    $conflicts = $this->confirm($item->asset_id, $input, $item->id);
                }
                $item->queued = false;
                $item->responsible_membership_id = $this->context->membership()->id;
            } elseif ($action === 'cancel') {
                if ($item->certificates()->exists()) {
                    throw ValidationException::withMessages(['status' => 'Confira a destinação do documento antes de cancelar.']);
                }
                $this->unlink($actor, $item);
                $item->status = ExecutionItemStatus::Cancelled;
                $item->non_execution_reason = $input['reason'];
            } elseif ($action === 'change_asset') {
                $conflicts = $this->replaceAsset($actor, $order, $item, $input);
            } else {
                $item->queued = true;
            }
            $item->assignment_version++;
            $item->save();
            $this->audit->current($actor, 'service_execution_item.'.$action, 'service_execution_item', $item->id, $before, $item->only($fields) + ['work_order_id' => $order->id, 'reason' => $input['reason'] ?? null, 'confirmed_conflicts' => $conflicts], customerId: $item->customer_id);

            return $item->refresh();
        });
    }

    private function unlink(User $actor, ServiceExecutionItem $item): void
    {
        if (! $item->owns_equipment_link) {
            return;
        }
        $item->plannedItem->equipmentLinks()->where('asset_id', $item->asset_id)->where('origin', 'execution')->lockForUpdate()->first()?->update(['active' => null, 'removed_at' => now(), 'removed_by' => $actor->id]);
        $item->owns_equipment_link = false;
    }

    private function replaceAsset(User $actor, WorkOrder $order, ServiceExecutionItem $item, array $input): array
    {
        if (! $item->asset_id || $item->repeated_from_item_id || $item->technicalRecords()->exists() || $item->attachments()->exists() || $item->certificates()->exists()) {
            throw ValidationException::withMessages(['asset_id' => 'Não é possível trocar o equipamento. Em caso de engano, cancele a execução.']);
        }
        $id = Validator::make($input, ['asset_id' => 'required|integer|min:1'])->validate()['asset_id'];
        $asset = Asset::where('customer_id', $order->customer_id)->where('status', 'active')->lockForUpdate()->find($id);
        $line = $item->plannedItem;
        if (! $asset || ! $item->service->acceptsAssetType($asset->asset_type_id) || ($line && ($line->asset_id || $line->service_id !== $item->service_id || ($line->asset_type_id && $line->asset_type_id !== $asset->asset_type_id) || $line->work_order_revision_id !== $order->releasedRevision->id))
            || $order->executionItems()->where('asset_id', $id)->where('service_id', $item->service_id)->where('status', '!=', 'cancelled')->exists()) {
            throw ValidationException::withMessages(['asset_id' => 'Selecione um equipamento compatível e disponível nesta OS.']);
        }
        $conflicts = $this->confirm($asset->id, $input, $item->id);
        $this->unlink($actor, $item);
        if ($line && ! $line->equipmentLinks()->where('asset_id', $id)->exists()) {
            ItemEquipment::add($line, [$asset->id], 'execution', 'asset_id');
            $item->owns_equipment_link = true;
        }
        $item->asset_id = $asset->id;
        $item->asset_snapshot = self::snapshot($asset, $order);

        return $conflicts;
    }

    public static function snapshot(Asset $asset, WorkOrder $order): array
    {
        return $asset->only('id', 'internal_code', 'name', 'tag', 'serial_number', 'manufacturer', 'model', 'asset_type_id', 'asset_type_version_id', 'specifications')
                    + app(AssetLocation::class)->snapshot($asset) + ['customer_address' => $order->customer->primaryLocation?->address];
    }
}
