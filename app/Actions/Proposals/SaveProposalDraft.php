<?php

namespace App\Actions\Proposals;

use App\Models\CustomerRequestItem;
use App\Models\Proposal;
use App\Models\ProposalItem;
use App\Models\ProposalRevision;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class SaveProposalDraft
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit, private ResolveProposalDraft $resolver) {}

    /** @param array<int, CustomerRequestItem> $origins Authorized source items supplied by ConvertCustomerRequest. */
    public function execute(User $actor, array $input, ?Proposal $record = null, ?string $fingerprint = null, array $origins = [], array $displayedLocations = []): Proposal
    {
        return $this->transaction->run(function () use ($actor, $input, $record, $fingerprint, $origins, $displayedLocations) {
            $gate = Gate::forUser($actor);
            $gate->authorize('create', Proposal::class);
            $memberId = $this->context->membership()->id;
            $proposal = $record ? Proposal::query()->lockForUpdate()->findOrFail($record->id) : null;
            $revision = null;
            $before = [];
            if ($proposal) {
                $gate->authorize('update', $proposal);
                $revision = $proposal->draftRevision()->lockForUpdate()->firstOrFail();
                $revision->setRelation('items', $revision->items()->lockForUpdate()->get());
                $proposal->setRelation('draftRevision', $revision);
                if ($proposal->fingerprint() !== $fingerprint) {
                    throw ValidationException::withMessages(['revision' => 'O rascunho mudou. Reabra a proposta antes de salvar.']);
                }
                $before = $proposal->draftData();
                // Omitted fields must not silently erase legacy text. Explicit blanks clear it.
                $input += Arr::only($before, ['supplier_responsibilities', 'customer_responsibilities']);
            } else {
                Validator::make($input, ['registration_key' => 'required|uuid'])->validate();
            }

            $plan = $this->resolver->execute($input);
            if ($proposal && $proposal->customer_id !== $plan['customer_id']) {
                throw ValidationException::withMessages(['customer_id' => 'O cliente da proposta é permanente.']);
            }

            if (! $proposal) {
                $existing = Proposal::query()->where('registration_key', $input['registration_key'])->lockForUpdate()->first();
                if ($existing) {
                    $gate->authorize('view', $existing);
                    $expected = ['customer_id' => $plan['customer_id']] + Arr::only($plan['revision'], ProposalRevision::FIELDS)
                        + ['items' => collect($plan['items'])->map(fn ($line) => Arr::only($line, ProposalItem::FIELDS))->all()];
                    $actual = $existing->draftRevision ? $existing->draftData() : [];
                    if ($actual) {
                        $actual['items'] = collect($actual['items'])->map(fn ($line) => Arr::only($line, ProposalItem::FIELDS))->all();
                    }
                    if ($existing->created_by_membership_id !== $memberId || $actual != $expected) {
                        throw ValidationException::withMessages(['registration_key' => 'Esta solicitação já foi utilizada. Consulte a lista de propostas antes de criar outra.']);
                    }

                    return $existing;
                }
                $proposal = Proposal::query()->create(['customer_id' => $plan['customer_id'], 'created_by_membership_id' => $memberId, 'registration_key' => $input['registration_key']]);
                $revision = $proposal->revisions()->create($plan['revision'] + ['customer_id' => $proposal->customer_id, 'created_by_membership_id' => $memberId]);
            } else {
                $revision->fill($plan['revision'])->save();
            }

            $current = $revision->items()->lockForUpdate()->get()->keyBy('id');
            $kept = [];
            $nextLine = (int) $current->max('line_no') + 1;
            foreach ($plan['items'] as $index => $line) {
                if ($line['asset_location_hash'] && isset($displayedLocations[$line['asset_id']])
                    && $line['asset_location_hash'] !== $displayedLocations[$line['asset_id']]) {
                    throw ValidationException::withMessages(["items.$index.asset_id" => 'A localização mudou durante a edição. Confira o local atualizado e salve novamente.']);
                }
                $item = filled($line['id'] ?? null) ? $current->get($line['id']) : null;
                if (filled($line['id'] ?? null) && ! $item) {
                    throw ValidationException::withMessages(["items.$index.service_id" => 'O item pertence a outro rascunho ou foi removido.']);
                }
                $values = Arr::except($line, ['id']);
                if ($item) {
                    $item->fill($values)->save();
                } else {
                    $item = $revision->items()->create($values + ['customer_id' => $proposal->customer_id, 'line_no' => $nextLine++, 'source_request_item_id' => $origins[$index]->id ?? null]);
                }
                $kept[] = $item->id;
            }
            $revision->items()->whereNotIn('id', $kept)->delete();
            $proposal->refresh()->load('draftRevision.items');
            $after = $proposal->draftData();
            $this->audit->current($actor, $record ? 'proposal.draft_updated' : 'proposal.draft_created', 'proposal', $proposal->id, $before,
                $after + $proposal->draftRevision->only('subtotal', 'discount_total', 'grand_total'), ['revision_id' => $revision->id], $proposal->customer_id);

            return $proposal;
        });
    }
}
