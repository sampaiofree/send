<?php

namespace App\Actions\Proposals;

use App\Models\Proposal;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final readonly class CancelProposal
{
    public function __construct(private TenantContext $context, private AuthorizationTransaction $transaction, private ActivityRecorder $audit, private ShareProposal $share) {}

    public function execute(User $actor, Proposal $proposal, string $reason): Proposal
    {
        return $this->transaction->run(function () use ($actor, $proposal, $reason) {
            $record = Proposal::query()->lockForUpdate()->findOrFail($proposal->id);
            Gate::forUser($actor)->authorize('cancel', $record);
            $reason = trim($reason);
            Validator::make(compact('reason'), ['reason' => 'required|string|max:2000'])->validate();

            $revision = $record->latestRevision()->lockForUpdate()->firstOrFail();
            $this->share->revokeForCancellation($actor, $record);
            $at = now('UTC')->format('Y-m-d H:i:s.u');
            // Cancellation belongs to the negotiation. Keep every revision and decision intact.
            $updated = Proposal::query()->whereKey($record->id)->whereNull('cancelled_at')->toBase()->update([
                'cancelled_at' => $at, 'cancelled_by_membership_id' => $this->context->membership()->id,
                'cancellation_reason' => $reason, 'updated_at' => $at,
            ]);
            throw_unless($updated === 1, AuthorizationException::class);
            $this->audit->current($actor, 'proposal.cancelled', 'proposal', $record->id,
                ['status' => $revision->displayStatus(), 'revision_id' => $revision->id],
                ['status' => 'cancelled', 'reason' => $reason], customerId: $record->customer_id);

            return $record->refresh();
        });
    }
}
