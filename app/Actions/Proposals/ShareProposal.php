<?php

namespace App\Actions\Proposals;

use App\Models\CommunicationDelivery;
use App\Models\Proposal;
use App\Models\ProposalRevision;
use App\Models\ProposalShareLink;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Proposals\SharedProposalPdf;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class ShareProposal
{
    public function __construct(private TenantContext $context, private AuthorizationTransaction $transaction, private ActivityRecorder $audit, private SharedProposalPdf $pdf) {}

    public function eligible(User $actor, int $proposalId, int $revisionId, ?ProposalRevision $verified = null): ProposalRevision
    {
        $lock = $verified !== null;
        $proposal = Proposal::query()->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($proposalId);
        Gate::forUser($actor)->authorize('share', $proposal);
        $revision = $proposal->revisions()->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($revisionId);
        if ($proposal->current_revision_id !== $revisionId || $revision->displayStatus() !== 'awaiting_approval' || $revision->customer_id !== $proposal->customer_id) {
            throw ValidationException::withMessages(['document' => 'Confira a revisão vigente, a situação e a validade da proposta.']);
        }
        if ($proposal->draftBlocksApproval()) {
            throw ValidationException::withMessages(['document' => Proposal::DRAFT_DELIVERY_BLOCKER]);
        }
        $revision->setRelation('proposal', $proposal);
        SharedProposalPdf::origin();
        $this->pdf->verify($revision, $verified);

        return $revision;
    }

    public function copy(User $actor, int $proposalId, int $revisionId): string
    {
        $verified = $this->eligible($actor, $proposalId, $revisionId);

        return $this->transaction->run(function () use ($actor, $proposalId, $revisionId, $verified) {
            $revision = $this->eligible($actor, $proposalId, $revisionId, $verified);
            $link = $this->obtain($actor, $revision);
            $this->audit->current($actor, 'proposal.link_accessed', 'proposal_share_link', $link->id, context: ['revision_id' => $revisionId], customerId: $revision->customer_id);

            return $this->url($link, $revision);
        });
    }

    public function obtain(User $actor, ProposalRevision $revision): ProposalShareLink
    {
        Gate::forUser($actor)->authorize('share', $revision->proposal);
        $link = ProposalShareLink::query()->where('revision_id', $revision->id)->whereNull('revoked_at')->lockForUpdate()->first();
        if (! $link) {
            $token = bin2hex(random_bytes(32));
            $link = ProposalShareLink::create($revision->only(['proposal_id', 'customer_id', 'pdf_file_id', 'content_hash']) + [
                'revision_id' => $revision->id, 'sha256' => $revision->pdfFile->sha256, 'token' => $token, 'digest' => hash('sha256', $token), 'membership_id' => $this->context->membership()->id,
            ]);
            $this->audit->current($actor, 'proposal.link_created', 'proposal_share_link', $link->id, context: ['revision_id' => $revision->id], customerId: $revision->customer_id);
        }
        $this->url($link, $revision);

        return $link;
    }

    public function url(ProposalShareLink $link, ProposalRevision $revision): string
    {
        if ($link->revoked_at || $link->revision_id !== $revision->id || $link->pdf_file_id !== $revision->pdf_file_id || $link->content_hash !== $revision->content_hash
            || $link->sha256 !== $revision->pdfFile->sha256 || ! hash_equals($link->digest, hash('sha256', $link->token))) {
            throw ValidationException::withMessages(['document' => 'O link está indisponível. Confira o documento e o histórico.']);
        }

        return SharedProposalPdf::origin().'/p/'.$link->token;
    }

    public function revoke(User $actor, int $proposalId, int $revisionId, int $linkId, string $reason): void
    {
        $this->transaction->run(function () use ($actor, $proposalId, $revisionId, $linkId, $reason) {
            $proposal = Proposal::query()->lockForUpdate()->findOrFail($proposalId);
            Gate::forUser($actor)->authorize('share', $proposal);
            Validator::make(compact('reason'), ['reason' => 'required|string|max:500'])->validate();
            $link = ProposalShareLink::query()->where('proposal_id', $proposalId)->where('revision_id', $revisionId)->whereNull('revoked_at')->lockForUpdate()->findOrFail($linkId);
            $this->close($actor, $link, $reason);
        });
    }

    public function supersede(User $actor, Proposal $proposal): void
    {
        Gate::forUser($actor)->authorize('issue', $proposal);
        $link = ProposalShareLink::query()->where('proposal_id', $proposal->id)->where('revision_id', $proposal->current_revision_id)->whereNull('revoked_at')->lockForUpdate()->first();
        if ($link) {
            $this->close($actor, $link, 'Revisão substituída.');
        }
    }

    public function revokeForCancellation(User $actor, Proposal $proposal): void
    {
        Gate::forUser($actor)->authorize('cancel', $proposal);
        $links = ProposalShareLink::query()->where('proposal_id', $proposal->id)->whereNull('revoked_at')->lockForUpdate()->get();
        foreach ($links as $link) {
            $this->close($actor, $link, 'Proposta cancelada.');
        }
    }

    private function close(User $actor, ProposalShareLink $link, string $reason): void
    {
        $link->update(['token' => null, 'revoked_at' => now(), 'revoked_by' => $this->context->membership()->id, 'reason' => $reason]);
        $cancelled = CommunicationDelivery::query()->where('status', 'pending')->whereHas('batch.document', fn ($q) => $q->where('link_id', $link->id))
            ->update(['status' => 'cancelled', 'reason' => 'link_revoked']);
        $this->audit->current($actor, 'proposal.link_revoked', 'proposal_share_link', $link->id, context: ['revision_id' => $link->revision_id, 'cancelled' => $cancelled], customerId: $link->customer_id);
    }
}
