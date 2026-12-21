<?php

namespace App\Actions\Proposals;

use App\Enums\WorkOrderStatus;
use App\Models\Proposal;
use App\Models\ServiceCase;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class LinkProposalDraft
{
    public function __construct(private AuthorizationTransaction $transaction, private ActivityRecorder $audit) {}

    public function execute(User $actor, Proposal $record, int $orderId): WorkOrder
    {
        return $this->transaction->run(function () use ($actor, $record, $orderId) {
            $proposal = Proposal::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('linkDraft', $proposal);
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($orderId);
            Gate::forUser($actor)->authorize('update', $order);
            if ($order->source_proposal_id === $proposal->id) {
                return $order;
            }
            if (ServiceCase::enabled()) {
                throw ValidationException::withMessages(['work_order_id' => 'Não é possível juntar atendimentos já numerados.']);
            }
            if ($proposal->workOrder()->exists() || $order->customer_id !== $proposal->customer_id
                || $order->source_proposal_id || $order->operational_status !== WorkOrderStatus::Draft
                || $proposal->revisions()->where('status', 'approved')->exists()) {
                throw ValidationException::withMessages(['work_order_id' => 'Selecione um rascunho disponível do mesmo cliente, anterior ao primeiro aceite.']);
            }
            WorkOrder::query()->whereKey($order->id)->linkProposal($proposal);
            $this->audit->current($actor, 'proposal.work_order_linked', 'work_order', $order->id, after: ['proposal_id' => $proposal->id], customerId: $order->customer_id);

            return $order->refresh();
        });
    }
}
