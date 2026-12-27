<?php

namespace App\Models\Builders;

use App\Enums\DocumentNumberState;
use App\Enums\DocumentType;
use App\Enums\FilePurpose;
use App\Models\CustomerRequest;
use App\Models\DocumentNumber;
use App\Models\Proposal;
use App\Models\ProposalDecision;
use App\Models\ProposalItem;
use App\Models\ProposalRevision;
use App\Models\ServiceCase;
use App\Models\StoredFile;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;

final class ProposalBuilder extends TenantBuilder
{
    protected function assertMutableColumns(array $columns): void
    {
        parent::assertMutableColumns($columns);
        $columns = array_map(fn ($column) => Str::afterLast($column, '.'), $columns);
        throw_if($this->model instanceof Proposal || array_intersect($columns, ['id', 'customer_id', 'proposal_id', 'proposal_revision_id', 'line_no', 'source_request_item_id', 'created_by_membership_id', 'revision_no', 'status', 'snapshot', 'pdf_file_id', 'formalized_at', 'formalized_by_membership_id', 'base_revision_id', 'change_reason', 'content_hash', 'draft_slot', 'service_snapshot']), AuthorizationException::class);
        $this->callScope(fn () => $this->model instanceof ProposalRevision
            ? $this->editableDraft()
            : $this->whereIn('proposal_revision_id', ProposalRevision::query()->select('id')->editableDraft()));
    }

    public function freezeItem(ProposalRevision $revision, array $snapshot): int
    {
        throw_unless($this->model instanceof ProposalItem && $revision->status === 'draft', AuthorizationException::class);

        return $this->where('proposal_revision_id', $revision->id)->where('customer_id', $revision->customer_id)
            ->whereIn('proposal_revision_id', ProposalRevision::query()->select('id')->editableDraft())
            ->whereNull('service_snapshot')->toBase()->update(['service_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'updated_at' => now('UTC')]);
    }

    public function formalize(StoredFile $file, array $snapshot, string $hash, int $memberId): int
    {
        throw_unless($this->model instanceof ProposalRevision && $file->purpose === FilePurpose::ProposalPdf && $file->status === 'ready', AuthorizationException::class);

        return $this->editableDraft()->where('customer_id', $file->customer_id)->toBase()->update([
            'status' => 'awaiting_approval', 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            'notes' => $snapshot['terms']['notes'],
            'content_hash' => $hash, 'pdf_file_id' => $file->id, 'formalized_by_membership_id' => $memberId,
            'formalized_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'updated_at' => now('UTC'),
        ]);
    }

    public function recordDecision(ProposalDecision $decision): int
    {
        throw_unless($this->model instanceof ProposalRevision && in_array($decision->decision, ['approved', 'rejected'], true), AuthorizationException::class);

        return $this->whereKey($decision->proposal_revision_id)->where('proposal_id', $decision->proposal_id)->where('customer_id', $decision->customer_id)->where('status', 'awaiting_approval')
            ->whereHas('proposal', fn ($q) => $q->whereNull('cancelled_at'))
            ->toBase()->update(['status' => $decision->decision, 'updated_at' => now('UTC')]);
    }

    public function adoptRevision(ProposalRevision $revision, DocumentNumber $number, ?int $previousId): int
    {
        throw_unless($this->model instanceof Proposal && $revision->status === 'awaiting_approval'
            && $number->document_type === DocumentType::Proposal && $number->state === DocumentNumberState::Assigned
            && ($number->format_snapshot['proposal_id'] ?? null) === $revision->proposal_id, AuthorizationException::class);

        return $this->whereKey($revision->proposal_id)->whereNull('cancelled_at')->where('customer_id', $revision->customer_id)->where('current_revision_id', $previousId)
            ->where(fn ($query) => $query->whereNull('document_number_id')->orWhere('document_number_id', $number->id))
            ->toBase()->update(['current_revision_id' => $revision->id, 'document_number_id' => $number->id, 'updated_at' => now('UTC')]);
    }

    public function createDirect(int $customerId, string $key): Proposal
    {
        $context = app(TenantContext::class);
        throw_unless($this->model instanceof Proposal && $this->getConnection()->transactionLevel() > 0 && ServiceCase::enabled()
            && $context->actor()->can('create', Proposal::class), AuthorizationException::class);
        $id = parent::insertGetId(['customer_id' => $customerId, 'created_by_membership_id' => $context->membership()->id,
            'registration_key' => $key, 'created_at' => now(), 'updated_at' => now()]);

        return Proposal::query()->findOrFail($id);
    }

    public function createFromRequest(CustomerRequest $request): Proposal
    {
        $context = app(TenantContext::class);
        throw_unless($this->model instanceof Proposal && $this->getConnection()->transactionLevel() > 0, AuthorizationException::class);
        $source = CustomerRequest::query()->lockForUpdate()->findOrFail($request->id);
        throw_unless($context->actor()->can('convert', $source), AuthorizationException::class);
        $id = parent::insertGetId([
            'customer_id' => $source->customer_id,
            'created_by_membership_id' => $context->membership()->id,
            'registration_key' => (string) Str::uuid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $source->proposals()->attach($id, $source->only('tenant_id', 'customer_id'));

        return Proposal::query()->findOrFail($id);
    }

    public function insertGetId(array $values, $sequence = null)
    {
        throw_if($this->model instanceof Proposal, AuthorizationException::class);
        if ($this->model instanceof ProposalRevision) {
            throw_unless(Proposal::query()->whereNull('cancelled_at')->lockForUpdate()->find($values['proposal_id'] ?? null), AuthorizationException::class);
        }
        if ($this->model instanceof ProposalItem) {
            throw_unless(ProposalRevision::query()->editableDraft()->lockForUpdate()->find($values['proposal_revision_id'] ?? null), AuthorizationException::class);
        }

        return parent::insertGetId($values, $sequence);
    }

    public function insert(array $values): bool
    {
        throw new AuthorizationException;
    }

    public function delete()
    {
        throw_unless($this->model instanceof ProposalItem, AuthorizationException::class);
        $this->assertMutableColumns([]);

        return parent::delete();
    }

    public function forceDelete()
    {
        throw new AuthorizationException;
    }
}
