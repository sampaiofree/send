<?php

namespace App\Services\WorkOrders;

use App\Enums\WorkOrderStatus;
use App\Models\WorkOrder;
use App\Models\WorkOrderCommercialAcceptance;
use App\Models\WorkOrderRevision;
use Illuminate\Validation\ValidationException;

final readonly class CommercialReleaseGuard
{
    public function initialBlocker(WorkOrder $order): ?string
    {
        if ($order->operational_status === WorkOrderStatus::AwaitingOpening) {
            return 'Abra a OS para iniciar o planejamento antes de liberar a execução.';
        }
        if ($order->operational_status !== WorkOrderStatus::Planning) {
            return null;
        }
        if (! $order->source_proposal_id) {
            return 'A liberação da OS exige uma proposta aprovada.';
        }
        $acceptance = $order->latestCommercialAcceptance()->first();
        if ($order->origin !== 'proposal' || ! $order->source_proposal_revision_id || ! $acceptance
            || $acceptance->decision->decision !== 'approved' || $acceptance->proposalRevision->status !== 'approved') {
            return 'A proposta vinculada ainda aguarda aceite comercial.';
        }
        if ($acceptance->latestApplication?->work_order_revision_id !== $order->initialRevision->id) {
            return 'Aplique o aceite comercial vigente ao rascunho.';
        }
        if (! ProposalOperationalPlan::matches($order->initialRevision, $acceptance->proposalRevision)) {
            return 'O escopo ou os itens planejados diferem da proposta aprovada. Confira o planejamento comercial.';
        }

        return null;
    }

    public function initial(WorkOrder $order): WorkOrderCommercialAcceptance
    {
        if ($reason = $this->initialBlocker($order)) {
            throw ValidationException::withMessages(['revision' => $reason]);
        }

        return $order->latestCommercialAcceptance()->firstOrFail();
    }

    public function revision(WorkOrder $order, WorkOrderRevision $revision): ?WorkOrderCommercialAcceptance
    {
        $acceptance = $order->latestCommercialAcceptance()->first();
        if (! $acceptance) {
            return null;
        }
        $application = $acceptance->latestApplication;
        if (! $application || $application->revision->status === 'abandoned' || ($application->revision->status === 'draft' && $application->work_order_revision_id !== $revision->id)) {
            throw ValidationException::withMessages(['revision' => 'Aplique o aceite comercial vigente antes de liberar a revisão.']);
        }
        if ($application->work_order_revision_id === $revision->id) {
            if (! ProposalOperationalPlan::matches($revision, $acceptance->proposalRevision)) {
                throw ValidationException::withMessages(['revision' => 'O escopo ou os itens da revisão diferem da proposta aprovada. Confira o planejamento comercial.']);
            }

            return $acceptance;
        }

        return null;
    }

    public function authorization(WorkOrderCommercialAcceptance $acceptance): array
    {
        $decision = $acceptance->decision;

        return [
            'authorized_by_name' => $decision->authorized_by_name, 'occurred_at' => $decision->decided_at,
            'method' => $decision->method, 'reference' => $decision->reference ?? 'Aceite comercial #'.$decision->id,
            'evidence_file_id' => $decision->evidence_file_id, 'commercial_acceptance_id' => $acceptance->id,
        ];
    }
}
