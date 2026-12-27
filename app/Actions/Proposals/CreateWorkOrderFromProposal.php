<?php

namespace App\Actions\Proposals;

use App\Actions\WorkOrders\ApplyCommercialAcceptance;
use App\Enums\WorkOrderStatus;
use App\Models\Proposal;
use App\Models\ProposalDecision;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\ServiceCases\CaseRegistry;
use App\Services\Tenancy\TenantContext;
use App\Services\WorkOrders\ProposalOperationalPlan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class CreateWorkOrderFromProposal
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit, private ApplyCommercialAcceptance $application) {}

    public function execute(User $actor, ProposalDecision $decision): WorkOrder
    {
        return $this->transaction->run(function () use ($actor, $decision) {
            $decision = ProposalDecision::query()->lockForUpdate()->findOrFail($decision->id);
            $commercial = $decision->revision;
            $proposal = $commercial->proposal()->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('recordDecision', $proposal);
            throw_unless($decision->decision === 'approved' && $commercial->status === 'approved' && $proposal->current_revision_id === $commercial->id, AuthorizationException::class);
            $order = $proposal->workOrder()->lockForUpdate()->first();
            if ($order && $order->commercialAcceptances()->where('proposal_decision_id', $decision->id)->exists()) {
                return $order;
            }
            if ($order?->operational_status === WorkOrderStatus::Cancelled) {
                throw ValidationException::withMessages(['decision' => 'A OS vinculada foi cancelada. Abra outro atendimento para novos serviços.']);
            }
            if (! $order) {
                if ($proposal->draftBlocksApproval()) {
                    throw ValidationException::withMessages(['decision' => Proposal::DRAFT_APPROVAL_BLOCKER]);
                }
                $order = new WorkOrder([
                    'customer_id' => $proposal->customer_id, 'direct_reason' => 'Atendimento vinculado à proposta '.$proposal->number->display_number.'.',
                    'created_by_membership_id' => $this->context->membership()->id,
                ]);
                $order->origin = 'proposal';
                $order->source_proposal_id = $proposal->id;
                $order->source_proposal_revision_id = $commercial->id;
                $order->save();
                app(CaseRegistry::class)->register(proposal: $proposal, order: $order);
                $order->refresh();
                $order->revisions()->create(['customer_id' => $order->customer_id, 'created_by_membership_id' => $this->context->membership()->id]);
                $this->audit->current($actor, 'work_order.created_from_proposal', 'work_order', $order->id, after: ['proposal_id' => $proposal->id, 'source_proposal_revision_id' => $commercial->id], customerId: $order->customer_id);
            } elseif ($order->origin === 'direct') {
                throw_unless(WorkOrder::query()->whereKey($order->id)->adoptProposal($commercial) === 1, AuthorizationException::class);
                $order->refresh();
            }

            $previous = $order->latestCommercialAcceptance()->first();
            $hash = ProposalOperationalPlan::hash($commercial);
            // Older stored hashes did not include printed responsibilities. Compare both frozen
            // revisions under the same rule without rewriting the previous acceptance.
            $changed = ! $previous || ! hash_equals(ProposalOperationalPlan::hash($previous->proposalRevision), $hash);
            $acceptance = $order->commercialAcceptances()->create([
                'customer_id' => $order->customer_id, 'proposal_id' => $proposal->id, 'proposal_revision_id' => $commercial->id,
                'proposal_decision_id' => $decision->id, 'planning_changed' => $changed, 'planning_hash' => $hash,
            ]);
            $this->audit->current($actor, 'work_order.commercial_accepted', 'work_order', $order->id, after: ['acceptance_id' => $acceptance->id, 'proposal_revision_id' => $commercial->id, 'planning_changed' => $changed], customerId: $order->customer_id);

            $previousApplication = $previous?->latestApplication;
            if (! $changed && $previousApplication && $previousApplication->revision->status !== 'abandoned') {
                $target = $previousApplication->revision->status === 'draft' ? $previousApplication->revision : $order->releasedRevision;
                $this->application->recordApplication($actor, $order, $acceptance, $target);
            } elseif ($order->operational_status === WorkOrderStatus::Planning && $previous
                && (! $previousApplication || ! ProposalOperationalPlan::matches($order->initialRevision, $previous->proposalRevision))) {
                // Keep manual changes until the planner explicitly applies the new terms.
                $this->audit->current($actor, 'work_order.commercial_planning_pending', 'work_order', $order->id,
                    after: ['acceptance_id' => $acceptance->id, 'reason' => 'O planejamento diverge do aceite anterior.'], customerId: $order->customer_id);
            } elseif ($order->operational_status->isBeforeRelease()
                || (Gate::forUser($actor)->allows('revise', $order) && ! $order->draftRevision()->exists())) {
                try {
                    // A commercial acceptance remains recorded even if current operational
                    // references require attention or a separate draft already exists.
                    $this->transaction->run(fn () => $this->application->prepare($actor, $order, $acceptance));
                } catch (ValidationException $failure) {
                    $this->audit->current($actor, 'work_order.commercial_planning_pending', 'work_order', $order->id, after: ['acceptance_id' => $acceptance->id, 'reason' => $failure->getMessage()], customerId: $order->customer_id);
                }
            }

            return $order->refresh();
        });
    }
}
