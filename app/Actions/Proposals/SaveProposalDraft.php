<?php

namespace App\Actions\Proposals;

use App\Actions\ServiceCases\ItemEquipment;
use App\Enums\CustomerRequestStatus;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\ServiceCase;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Company\CompanyReadiness;
use App\Services\PlannedMode;
use App\Services\ServiceCases\CaseRegistry;
use App\Services\ServiceCases\EquipmentMode;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class SaveProposalDraft
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit, private ResolveProposalDraft $resolver) {}

    public function execute(User $actor, array $input, ?Proposal $record = null, ?string $fingerprint = null, ?int $sourceRequestId = null, bool $importing = false, array $confirmedItems = [], bool $preserveImports = false): Proposal
    {
        return $this->transaction->run(function () use ($actor, $input, $record, $fingerprint, $sourceRequestId, $importing, $confirmedItems, $preserveImports) {
            $gate = Gate::forUser($actor);
            $gate->authorize('create', Proposal::class);
            $memberId = $this->context->membership()->id;
            $proposal = $record ? Proposal::query()->lockForUpdate()->findOrFail($record->id) : null;
            $origins = [];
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
                $input += Arr::only($before, ['reviewer_name', 'supplier_responsibilities', 'customer_responsibilities', 'technical_scope', 'general_conditions']);
            } else {
                if (! $sourceRequestId && ServiceCase::enabled()) {
                    Validator::make($input, ['registration_key' => 'required|uuid'])->validate();
                    if ($existing = Proposal::query()->where('registration_key', $input['registration_key'])->lockForUpdate()->first()) {
                        abort_unless($existing->customer_id === (int) ($input['customer_id'] ?? 0) && $existing->created_by_membership_id === $memberId, 403);

                        return $existing;
                    }
                    app(CompanyReadiness::class)->assertCanStart();
                } elseif (! $sourceRequestId) {
                    throw ValidationException::withMessages(['source' => 'Gere a proposta a partir de uma solicitação.']);
                }
                if ($sourceRequestId) {
                    [$request, $origins] = $this->source($actor, $sourceRequestId, $input);
                }
                $input += ['reviewer_name' => $actor->name];
                if (! array_key_exists('technical_scope', $input) || ! array_key_exists('general_conditions', $input)) {
                    $input += TenantSetting::proposalDefaults();
                }
            }

            if ($importing) {
                abort_unless(ServiceCase::navigation() && ! $proposal && $sourceRequestId && count($origins) === count($input['items']), 403);
            }
            $existing = array_column($before['items'] ?? [], null, 'id');
            $pending = [];
            $unchanged = [];
            if ($preserveImports && $proposal && ServiceCase::navigation()) {
                // Only unchanged rows from the locked import may remain incomplete.
                $imports = $revision->items->where('needs_completion', true)->keyBy('id');
                foreach (array_values($input['items']) as $index => $line) {
                    $id = $line['id'] ?? null;
                    if ($line !== ($existing[$id] ?? null)) {
                        continue;
                    }
                    $unchanged[] = $index;
                    if ($imports->has($id)) {
                        $pending[] = $index;
                    }
                }
                $input = PlannedMode::changeDefault($input, $before['default_mode']);
            }
            $plan = $this->resolver->execute($input, $importing, $existing, $origins, $confirmedItems, $pending, $unchanged);
            if ($proposal && $proposal->customer_id !== $plan['customer_id']) {
                throw ValidationException::withMessages(['customer_id' => 'O cliente da proposta é permanente.']);
            }

            if (! $proposal) {
                $proposal = $sourceRequestId ? Proposal::query()->createFromRequest($request) : Proposal::query()->createDirect($plan['customer_id'], $input['registration_key']);
                app(CaseRegistry::class)->register($request ?? null, $proposal);
                $revision = $proposal->revisions()->make(['customer_id' => $proposal->customer_id, 'created_by_membership_id' => $memberId]);
            }
            $revision->setRelation('proposal', $proposal);
            $revision->validateDraftNotes($plan['revision']['notes']);
            $defaultMode = array_key_exists('default_mode', $plan['revision']) ? $plan['revision']['default_mode'] : $revision->default_mode;
            EquipmentMode::assertPlan($revision, $plan['items'], $defaultMode, $origins, $request ?? null);
            $revision->fill($plan['revision'])->save();

            $current = $revision->items()->lockForUpdate()->get()->keyBy('id');
            $kept = [];
            $nextLine = (int) $current->max('line_no') + 1;
            foreach ($plan['items'] as $index => $line) {
                $item = filled($line['id'] ?? null) ? $current->get($line['id']) : null;
                if (filled($line['id'] ?? null) && ! $item) {
                    throw ValidationException::withMessages(["items.$index.service_id" => 'O item pertence a outro rascunho ou foi removido.']);
                }
                $values = Arr::except($line, ['id']);
                if ($item) {
                    $item->fill($values + ['needs_completion' => false])->save();
                } else {
                    $item = $revision->items()->create($values + ['customer_id' => $proposal->customer_id, 'line_no' => $nextLine++, 'source_request_item_id' => $origins[$index]->id ?? null]);
                }
                if ($item->wasRecentlyCreated) {
                    ItemEquipment::inherit($item, $origins[$index] ?? null);
                } else {
                    ItemEquipment::add($item);
                }
                $kept[] = $item->id;
            }
            ItemEquipment::guardRemoval($current->except($kept));
            $revision->items()->whereNotIn('id', $kept)->delete();
            $proposal->refresh()->load('draftRevision.items');
            $after = $proposal->draftData();
            $this->audit->current($actor, $record ? 'proposal.draft_updated' : 'proposal.draft_created', 'proposal', $proposal->id, $before,
                $after + $proposal->draftRevision->only('subtotal', 'discount_total', 'grand_total'), ['revision_id' => $revision->id], $proposal->customer_id);

            if (! $record && $sourceRequestId) {
                $previous = $request->status->value;
                if (! ServiceCase::enabled()) {
                    $request->status = CustomerRequestStatus::Converted;
                    $request->version++;
                    $request->save();
                }
                $this->audit->current($actor, 'customer_request.converted', 'customer_request', $request->id, ['status' => $previous], ['status' => $request->status->value, 'proposal_id' => $proposal->id], customerId: $request->customer_id);
            }

            return $proposal;
        });
    }

    private function source(User $actor, int $id, array $input): array
    {
        $request = CustomerRequest::query()->lockForUpdate()->findOrFail($id);
        $gate = Gate::forUser($actor);
        $gate->authorize('view', $request);
        if (! $request->awaitingProposal()) {
            throw ValidationException::withMessages(['source' => 'A solicitação não está mais aguardando proposta. Consulte a fila comercial.']);
        }
        $gate->authorize('convert', $request);
        if (isset($input['source_version']) && $input['source_version'] !== $request->version) {
            throw ValidationException::withMessages(['source' => 'Os itens da solicitação mudaram. Reabra a conversão para conferir os valores.']);
        }
        if ((int) ($input['customer_id'] ?? 0) !== $request->customer_id) {
            throw ValidationException::withMessages(['customer_id' => 'Mantenha o cliente da solicitação.']);
        }
        Validator::make($input, [
            'items' => 'required|array|max:100',
            'items.*.source_request_item_id' => 'nullable|integer|min:1|distinct',
        ])->validate();
        $origins = [];
        $allowed = $request->items->load('equipmentLinks')->keyBy('id');
        foreach (array_values($input['items']) as $index => $line) {
            if (isset($line['source_request_item_id'])) {
                $origins[$index] = $allowed->get($line['source_request_item_id'])
                    ?? throw ValidationException::withMessages(["items.$index.service_id" => 'Item de origem indisponível nesta solicitação.']);
            }
        }

        return [$request, $origins];
    }
}
