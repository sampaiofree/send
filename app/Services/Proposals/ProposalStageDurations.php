<?php

namespace App\Services\Proposals;

use App\Models\ProposalRevision;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

final class ProposalStageDurations
{
    /** @param callable(string, CarbonImmutable, ?CarbonImmutable): void $record */
    public function collect(Builder $proposals, CarbonImmutable $now, string $timezone, callable $record): void
    {
        $visible = (clone $proposals)->select('proposals.id as proposal_id', 'proposals.tenant_id', 'proposals.customer_id', 'proposals.cancelled_at');
        $rows = ProposalRevision::query()
            ->joinSub($visible, 'p', fn (JoinClause $join) => $join
                ->on('p.tenant_id', 'proposal_revisions.tenant_id')
                ->on('p.customer_id', 'proposal_revisions.customer_id')
                ->on('p.proposal_id', 'proposal_revisions.proposal_id'))
            ->leftJoin('proposal_decisions as d', fn (JoinClause $join) => $join
                ->on('d.tenant_id', 'proposal_revisions.tenant_id')
                ->on('d.customer_id', 'proposal_revisions.customer_id')
                ->on('d.proposal_id', 'proposal_revisions.proposal_id')
                ->on('d.proposal_revision_id', 'proposal_revisions.id'))
            ->select(['p.cancelled_at', 'proposal_revisions.proposal_id', 'proposal_revisions.created_at',
                'proposal_revisions.formalized_at', 'proposal_revisions.valid_until', 'proposal_revisions.status', 'd.created_at as responded_at'])
            ->orderBy('proposal_revisions.proposal_id')->orderBy('proposal_revisions.revision_no')
            ->toBase()->cursor();

        foreach ($rows->chunkWhile(fn ($row, $key, $group) => $row->proposal_id === $group->last()->proposal_id) as $group) {
            $this->collectProposal(array_values($group->all()), $now, $timezone, $record);
        }
    }

    private function collectProposal(array $revisions, CarbonImmutable $now, string $timezone, callable $record): void
    {
        $cancelled = $this->instant($revisions[0]->cancelled_at);
        $pending = null;

        foreach ($revisions as $index => $revision) {
            $created = $this->instant($revision->created_at);
            $issued = $this->instant($revision->formalized_at);
            // A new draft continues an existing refusal or expiry without restarting the clock.
            $pending ??= $created;
            if (! $issued) {
                if ($revision->status !== 'draft') {
                    $pending = null;
                }

                continue;
            }
            if ($pending && $pending <= $issued && $issued <= $now && (! $cancelled || $issued <= $cancelled)) {
                $record('action_required', $pending, $issued);
            }
            $pending = null;

            $last = ! isset($revisions[$index + 1]);
            $until = $last ? $cancelled : $this->instant($revisions[$index + 1]->created_at);
            if (! $revision->valid_until || $issued > $now || (! $last && ! $until) || ($until && $until < $issued)) {
                continue;
            }

            $expires = CarbonImmutable::parse($revision->valid_until, $timezone)->addDay()->startOfDay()->utc();
            $response = $this->instant($revision->responded_at);
            // Only a response recorded while this revision was awaiting approval closes a sample.
            if ($response && $issued <= $response && $response <= $now && $response < $expires && (! $until || $response <= $until)) {
                $record('awaiting_approval', $issued, $response);
                if ($revision->status === 'rejected') {
                    $pending = $response;
                }
            } elseif ($revision->status !== 'approved' && $expires >= $issued && $expires <= $now && (! $until || $expires <= $until)) {
                $pending = $expires;
            } elseif (! $until && $revision->status === 'awaiting_approval' && $now < $expires) {
                $record('awaiting_approval', $issued, null);
            }
        }

        if ($pending && $pending <= $now && (! $cancelled || ($pending <= $cancelled && $cancelled <= $now))) {
            $record('action_required', $pending, $cancelled);
        }
    }

    private function instant(?string $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC');
    }
}
