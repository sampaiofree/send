<?php

namespace App\Actions\Proposals;

use App\Actions\ServiceCases\ItemEquipment;
use App\Models\Proposal;
use App\Models\ProposalItem;
use App\Models\ProposalRevision;
use App\Models\ServiceCase;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class CreateProposalRevision
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit) {}

    public function execute(User $actor, Proposal $record, int $baseId, string $reason): ProposalRevision
    {
        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => 'required|string|max:10000'])->validate();

        return $this->transaction->run(function () use ($actor, $record, $baseId, $reason) {
            $proposal = Proposal::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('revise', $proposal);
            if (ServiceCase::enabled() && ServiceCase::whereProposalId($proposal->id)->whereNotNull('commercial_changes')->exists()) {
                throw ValidationException::withMessages(['reason' => 'Prepare a revisão com as alterações salvas no atendimento.']);
            }
            if ($proposal->current_revision_id !== $baseId) {
                throw ValidationException::withMessages(['reason' => 'A revisão vigente mudou. Consulte a versão atual.']);
            }
            if ($draft = $proposal->draftRevision()->lockForUpdate()->first()) {
                if ($draft->base_revision_id === $baseId && $draft->change_reason === $reason) {
                    return $draft;
                }
                throw ValidationException::withMessages(['reason' => 'Já existe uma revisão em elaboração. Continue o rascunho existente.']);
            }
            $base = $proposal->revisions()->whereIn('status', ['awaiting_approval', 'approved', 'rejected'])->lockForUpdate()->findOrFail($baseId);
            $base->load('items');
            // Keep the original type, including any legacy mismatch, until the draft is reviewed.
            $data = Arr::only(ProposalRevision::snapshotTerms($base->snapshot), ProposalRevision::FIELDS);
            $data['notes'] = $base->draftNotes($data['notes'] ?? null);
            $today = now($this->context->tenant()->timezone)->toDateString();
            $data['issue_date'] = $today;
            $data['reviewer_name'] = $actor->name;
            if ($data['valid_until'] && $data['valid_until'] < $today) {
                $data['valid_until'] = null;
            }
            $revision = $proposal->revisions()->create($data + $base->only('default_mode', 'subtotal', 'discount_total', 'grand_total') + [
                'customer_id' => $proposal->customer_id, 'revision_no' => $base->revision_no + 1,
                'base_revision_id' => $base->id, 'change_reason' => $reason, 'created_by_membership_id' => $this->context->membership()->id,
            ]);
            $base->items->load('equipmentLinks');
            foreach ($base->items as $item) {
                $copy = $revision->items()->make($item->only([...ProposalItem::FIELDS, 'mode_override', 'asset_location_hash', 'source_request_item_id', 'line_no', 'line_total', ...ProposalItem::PRICING_FIELDS]) + ['customer_id' => $proposal->customer_id]);
                $copy->sort_order = $item->sort_order;
                $copy->save();
                ItemEquipment::inherit($copy, $item);
            }
            $this->audit->current($actor, 'proposal.revision_created', 'proposal', $proposal->id, after: ['revision_id' => $revision->id, 'revision_no' => $revision->revision_no, 'base_revision_id' => $base->id, 'reason' => $reason], customerId: $proposal->customer_id);

            return $revision->refresh();
        });
    }
}
