<?php

namespace App\Actions\WorkOrders;

use App\Enums\WorkOrderStatus;
use App\Models\ProposalItem;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderCommercialAcceptance;
use App\Models\WorkOrderRevision;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use App\Services\WorkOrders\ProposalOperationalPlan;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class ApplyCommercialAcceptance
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit, private ManageWorkOrderRevisions $revisions, private SavePlanningItems $items, private ResolvePlanning $resolver) {}

    public function execute(User $actor, WorkOrder $record, int $acceptanceId): WorkOrderRevision
    {
        return $this->transaction->run(function () use ($actor, $record, $acceptanceId) {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize($order->operational_status === WorkOrderStatus::Draft ? 'update' : 'revise', $order);
            $acceptance = $order->latestCommercialAcceptance()->lockForUpdate()->firstOrFail();
            if ($acceptance->id !== $acceptanceId) {
                throw ValidationException::withMessages(['acceptance' => 'O aceite comercial mudou. Consulte a situação atual da OS.']);
            }
            if ($application = $acceptance->latestApplication) {
                if ($application->revision->status !== 'abandoned' && ($application->revision->status !== 'draft' || ProposalOperationalPlan::matches($application->revision, $acceptance->proposalRevision))) {
                    return $application->revision;
                }
            }

            return $this->prepare($actor, $order, $acceptance);
        });
    }

    public function prepare(User $actor, WorkOrder $order, WorkOrderCommercialAcceptance $acceptance): WorkOrderRevision
    {
        $commercial = $acceptance->proposalRevision;
        $plan = ProposalOperationalPlan::from($commercial);
        if ($order->operational_status === WorkOrderStatus::Draft) {
            $revision = $order->initialRevision()->lockForUpdate()->firstOrFail();
        } else {
            Gate::forUser($actor)->authorize('revise', $order);
            $revision = $order->draftRevision()->lockForUpdate()->first();
            if (! $revision) {
                $revision = $this->revisions->create($actor, $order, (string) Str::uuid(), 'Adequação ao aceite comercial da proposta '.$commercial->proposal->number->display_number.' revisão '.$commercial->displayNumber().'.');
            }
        }

        $before = $revision->planningData();
        $available = $revision->items()->lockForUpdate()->get();
        $previousNumbers = ProposalItem::query()->where('customer_id', $order->customer_id)
            ->whereKey($available->pluck('source_proposal_item_id')->filter()->all())->pluck('line_no', 'id');
        $numbers = collect($commercial->snapshot['items'])->pluck('line_no', 'id');
        $identity = fn ($item) => implode(':', [$item['service_id'], $item['asset_type_id'], $item['asset_id'], $item['planned_mode']]);
        $targets = collect($plan['items'])->countBy($identity);
        $lines = [];
        foreach ($plan['items'] as $line) {
            $key = $identity($line);
            $matches = $available->filter(fn ($item) => $identity($item) === $key);
            // Proposal revisions retain line numbers, even for identical equipment types.
            $number = $numbers->get($line['source_proposal_item_id']);
            $sameLine = $matches->filter(fn ($item) => $number && $previousNumbers->get($item->source_proposal_item_id) === $number);
            $matched = $sameLine->count() === 1 ? $sameLine->sole() : null;
            if (! $matched && $targets[$key] === 1 && $matches->count() === 1) {
                $matched = $matches->sole();
            }
            if ($matched) {
                $line['id'] = $matched->id;
                $line['notes'] = $matched->notes;
                $available = $available->reject(fn ($item) => $item->id === $matched->id);
            }
            $lines[] = $line;
        }
        if ($available->contains(fn ($item) => filled($item->notes))) {
            throw ValidationException::withMessages(['acceptance' => 'Há observações operacionais em itens sem correspondência segura. Revise essas observações no planejamento antes de aplicar o aceite.']);
        }
        $revision->fill(Arr::only($plan, WorkOrderRevision::FIELDS) + $commercial->only('default_mode'))->save();
        $overrides = $commercial->items->pluck('mode_override', 'id');
        $this->items->execute($revision, $lines, array_map(fn ($line) => [
            'mode_override' => $overrides->get($line['source_proposal_item_id']),
        ], $lines));
        $revision->refresh();
        $this->recordApplication($actor, $order, $acceptance, $revision);
        if ($revision->revision_no > 0) {
            $revision->preview_snapshot = $this->revisions->snapshot($revision, $this->resolver->execute($revision->planningData(), false, $revision));
            $revision->save();
            // Fingerprints must use the JSON key order persisted by MySQL.
            $revision->refresh();
        }
        $this->audit->current($actor, 'work_order.commercial_planning_applied', 'work_order', $order->id, $before, $revision->planningData(), ['acceptance_id' => $acceptance->id, 'revision_id' => $revision->id], $order->customer_id);

        return $revision;
    }

    public function recordApplication(User $actor, WorkOrder $order, WorkOrderCommercialAcceptance $acceptance, WorkOrderRevision $revision): void
    {
        $acceptance->applications()->firstOrCreate(['work_order_revision_id' => $revision->id], [
            'customer_id' => $order->customer_id, 'work_order_id' => $order->id, 'actor_membership_id' => $this->context->membership()->id,
        ]);
        $this->audit->current($actor, 'work_order.commercial_linked', 'work_order', $order->id, after: ['acceptance_id' => $acceptance->id, 'proposal_revision_id' => $acceptance->proposal_revision_id, 'work_order_revision_id' => $revision->id], customerId: $order->customer_id);
    }
}
