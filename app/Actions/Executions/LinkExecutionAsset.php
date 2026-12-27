<?php

namespace App\Actions\Executions;

use App\Actions\ServiceCases\ItemEquipment;
use App\Enums\ExecutionItemStatus;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Executions\PlannedItemProgress;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class LinkExecutionAsset
{
    public function __construct(private AuthorizationTransaction $transaction, private PlannedItemProgress $progress) {}

    public function execute(User $actor, WorkOrder $order, int $lineId, int $assetId): void
    {
        $this->transaction->run(function () use ($actor, $order, $lineId, $assetId) {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($order->id);
            Gate::forUser($actor)->authorize('recordExecution', $order);
            $line = $order->releasedRevision->items()->lockForUpdate()->findOrFail($lineId);
            $this->progress->loadDestinations(collect([$line]));
            $covered = $line->coveredExecutions();
            $counts = $this->progress->calculate($line, $covered);
            $reserved = $line->equipmentLinks->pluck('asset_id')
                ->diff($covered->where('status', '!=', ExecutionItemStatus::Cancelled)->pluck('asset_id'))->count();
            if (! ItemEquipment::allowsEquipment($line) || bccomp($counts['available'], (string) ($reserved + 1), 3) < 0) {
                throw ValidationException::withMessages(['asset_id' => 'Não há vaga para outro equipamento. Atualize a lista.']);
            }
            if ($order->executionItems()->where('service_id', $line->service_id)->where('asset_id', $assetId)
                ->where('status', '!=', ExecutionItemStatus::Cancelled)->exists()) {
                throw ValidationException::withMessages(['asset_id' => 'Este equipamento já tem uma execução para o serviço.']);
            }
            ItemEquipment::add($line, [$assetId], 'assignment', 'asset_id');
        });
    }
}
