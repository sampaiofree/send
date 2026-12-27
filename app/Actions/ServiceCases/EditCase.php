<?php

namespace App\Actions\ServiceCases;

use App\Actions\Proposals\CreateProposalRevision;
use App\Actions\Proposals\ResolveProposalDraft;
use App\Actions\Proposals\SaveProposalDraft;
use App\Actions\WorkOrders\ManageWorkOrderRevisions;
use App\Actions\WorkOrders\ResolvePlanning;
use App\Models\ProposalItem;
use App\Models\ServiceCase;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\ServiceCases\CaseImpact;
use App\Services\ServiceCases\EquipmentMode;
use App\Services\ServiceCases\RevisionConfirmation;
use App\Services\WorkOrders\ProposalOperationalPlan;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class EditCase
{
    public function __construct(private AuthorizationTransaction $transaction, private ActivityRecorder $audit, private ResolvePlanning $planning) {}

    private function lock(User $actor, int $id, int $version, bool $commercial): ServiceCase
    {
        $case = ServiceCase::query()->lockForUpdate()->findOrFail($id);
        $document = $commercial ? $case->proposal : $case->workOrder;
        abort_unless($case->allowsChanges() && $document, 403);
        Gate::forUser($actor)->authorize('revise', $document);
        if ($case->version !== $version || $document->draftRevision()->exists()) {
            throw ValidationException::withMessages(['revision' => 'O atendimento mudou ou já há um rascunho. Reabra a ficha para conferir.']);
        }

        return $case;
    }

    public function commercial(User $actor, int $id, int $version, int $baseId, array $data, ?string $confirmed = null, bool $deleting = false, ?string $reason = null): ServiceCase
    {
        return $this->transaction->run(function () use ($actor, $id, $version, $baseId, $data, $confirmed, $deleting, $reason) {
            $case = $this->lock($actor, $id, $version, true);
            $base = $case->proposal->currentRevision;
            if ($base->id !== $baseId || ($case->commercial_changes && $case->commercial_changes['base'] !== $baseId)) {
                $this->changed();
            }
            $issued = CaseImpact::commercial($base);
            $prior = ($case->commercial_changes['data'] ?? []) + $issued;
            $data += Arr::only($prior, ['reviewer_name', 'technical_scope', 'general_conditions']);
            $existing = [];
            foreach ($prior['items'] as $line) {
                $key = $line['id'] ?? $line['pending_key'] ?? null;
                if ($key) {
                    $existing[$key] = $line;
                }
            }
            $resolved = app(ResolveProposalDraft::class)->execute($data, existing: $existing);
            abort_unless($resolved['customer_id'] === $case->customer_id, 403);
            $items = $base->items->keyBy('id');
            $working = $resolved['revision'];
            $base->validateDraftNotes($working['notes']);
            foreach ($resolved['items'] as $i => $line) {
                if (filled($line['id'] ?? null)) {
                    $item = $items->pull($line['id']);
                    if (! $item) {
                        throw ValidationException::withMessages(["items.$i.service_id" => 'Confira o item da revisão original.']);
                    }
                    $line['line_no'] = $item->line_no;
                }
                $working['items'][] = $line;
            }
            $defaultMode = array_key_exists('default_mode', $working) ? $working['default_mode'] : $base->default_mode;
            EquipmentMode::assertPlan($base, $working['items'] ?? [], $defaultMode);
            $diff = CaseImpact::compare($issued, $working);
            $released = $case->workOrder?->releasedRevision;
            $applied = $released ? (ProposalOperationalPlan::appliedTerms($released)['revision_id'] ?? $case->workOrder->source_proposal_revision_id) : null;
            $agreement = $applied ? $case->proposal->revisions()->findOrFail($applied) : null;
            $plan = $agreement ? CaseImpact::commercial($agreement) : null;
            $impact = $plan && CaseImpact::compare($plan, $working, true);
            if ($confirmed !== null || $deleting || $diff) {
                $visible = $diff && $impact && Gate::forUser($actor)->allows('view', $case->workOrder);
                RevisionConfirmation::check($case, $diff, (bool) $diff, $visible, [$baseId, $released?->id, $applied], [$working, $deleting], $confirmed);
            }
            if (! $diff && ! $case->commercial_changes) {
                return $case;
            }
            if ($diff) {
                $this->prepareProposal($actor, $case, $baseId, $working, $reason ?? '');
            } else {
                $case->commercial_changes = null;
            }

            return $this->save($actor, $case, 'commercial', $baseId, $this->prices($prior), $this->prices($working));
        });
    }

    public function followUp(User $actor, int $id, int $version, array $data): void
    {
        $this->transaction->run(function () use ($actor, $id, $version, $data) {
            $case = ServiceCase::query()->lockForUpdate()->findOrFail($id);
            $gate = Gate::forUser($actor);
            $gate->authorize('view', $case);
            abort_unless($case->workOrder && $gate->any(['update', 'revise'], $case->workOrder), 403);
            if ($case->version !== $version) {
                $this->changed();
            }
            $fields = ['internal_assignee_id', 'internal_delivery_date'];
            abort_if(array_diff(array_keys($data), $fields), 403);
            $values = Validator::make($data, [
                'internal_assignee_id' => 'nullable|integer|min:1',
                'internal_delivery_date' => 'nullable|date_format:Y-m-d',
            ])->validate();
            $before = $case->only($fields);
            if (array_key_exists('internal_assignee_id', $values)) {
                $gate->authorize('assign', WorkOrder::class);
                $member = $values['internal_assignee_id'];
                if ($member && ! $case->tenant->memberships()->whereKey($member)->where('status', 'active')
                    ->whereNull('disabled_at')->whereHas('user', fn ($q) => $q->whereNull('disabled_at'))->exists()) {
                    throw ValidationException::withMessages(['internal_assignee_id' => 'Selecione um responsável ativo da empresa.']);
                }
                $case->internal_assignee_id = $member;
            }
            if (array_key_exists('internal_delivery_date', $values)) {
                $case->internal_delivery_date = $values['internal_delivery_date'];
            }
            if ($case->isDirty($fields)) {
                $case->version++;
                $case->save();
                $this->audit->current($actor, 'service_case.follow_up', 'service_case', $case->id, $before, $case->only($fields), customerId: $case->customer_id);
            }
        });
    }

    public function planning(User $actor, int $id, int $version, int $baseId, array $data, ?string $confirmed = null): ServiceCase
    {
        return $this->transaction->run(function () use ($actor, $id, $version, $baseId, $data, $confirmed) {
            $case = $this->lock($actor, $id, $version, false);
            $base = $case->workOrder->releasedRevision;
            if ($base?->id !== $baseId) {
                $this->changed();
            }
            if (array_diff(array_keys($data), CaseImpact::PLAN)) {
                abort(403);
            }
            $changes = Validator::make($data, ['notes' => 'nullable|string|max:10000', 'expected_start_date' => 'nullable|date_format:Y-m-d', 'expected_delivery_date' => 'nullable|date_format:Y-m-d', 'coordinator_membership_id' => 'sometimes|required|integer'])->validate();
            $original = CaseImpact::planning($base);
            $changes += $original;
            if ((int) $changes['coordinator_membership_id'] !== (int) $original['coordinator_membership_id']) {
                Gate::forUser($actor)->authorize('assign', WorkOrder::class);
            }
            if (isset($data['coordinator_membership_id'])) {
                $this->planning->coordinator((int) $changes['coordinator_membership_id']);
            }
            if ($changes['expected_start_date'] && $changes['expected_delivery_date'] && $changes['expected_start_date'] > $changes['expected_delivery_date']) {
                throw ValidationException::withMessages(['expected_delivery_date' => 'A entrega deve ocorrer a partir do início previsto.']);
            }
            $diff = CaseImpact::fields($original, $changes, CaseImpact::PLAN);
            if (! $case->planning_changes) {
                if (! $diff) {
                    return $case;
                }
                RevisionConfirmation::check($case, $diff, false, true, [$baseId], $changes, $confirmed);
            }
            $case->planning_changes = $diff ? ['base' => $baseId, 'data' => $changes] : null;

            return $this->save($actor, $case, 'planning', $baseId);
        });
    }

    public function prepare(User $actor, int $id, int $version, bool $commercial, string $reason): void
    {
        $this->transaction->run(function () use ($actor, $id, $version, $commercial, $reason) {
            $case = $this->lock($actor, $id, $version, $commercial);
            $changes = $commercial ? $case->commercial_changes : $case->planning_changes;
            if (! $changes) {
                $this->changed();
            }
            $data = $changes['data'];
            if ($commercial) {
                $this->prepareProposal($actor, $case, $changes['base'], $data, $reason);
            } else {
                $order = $case->workOrder;
                if ($order->current_released_revision_id !== $changes['base']) {
                    $this->changed();
                }
                $case->planning_changes = null;
                $case->save();
                $action = app(ManageWorkOrderRevisions::class);
                $draft = $action->create($actor, $order, (string) Str::uuid(), $reason);
                $action->save($actor, $order, $draft->id, $draft->fingerprint(), $data + ['change_reason' => $reason] + $draft->planningData(), []);
            }
            $this->save($actor, $case, $commercial ? 'proposal_prepared' : 'order_prepared', $changes['base']);
        });
    }

    private function prepareProposal(User $actor, ServiceCase $case, int $baseId, array $data, string $reason): void
    {
        $proposal = $case->proposal;
        if ($proposal->current_revision_id !== $baseId) {
            $this->changed();
        }
        // Older cases can still contain changes saved before the draft was created.
        if ($case->commercial_changes) {
            $case->commercial_changes = null;
            $case->save();
        }
        $draft = app(CreateProposalRevision::class)->execute($actor, $proposal, $baseId, $reason);
        $data['notes'] = $draft->draftNotes($data['notes'] ?? null);
        $data += $draft->only('general_conditions', 'reviewer_name');
        $items = $draft->items->keyBy('line_no');
        $nextLine = $items->max('line_no') + 1;
        $expected = $data;
        foreach ($data['items'] as $index => $item) {
            $expected['items'][$index]['line_no'] ??= $nextLine++;
            $data['items'][$index] = Arr::only($item, [...ProposalItem::FIELDS, 'mode_override', 'classification_hint']) + ['id' => isset($item['line_no']) ? $items->get($item['line_no'])->id : null];
        }
        $proposal->refresh();
        $result = app(SaveProposalDraft::class)->execute($actor, ['customer_id' => $case->customer_id] + $data, $proposal, $proposal->fingerprint(), confirmedItems: $expected['items']);
        if (CaseImpact::compare(CaseImpact::commercial($result->draftRevision), $expected)) {
            $this->changed();
        }
        // fingerprint() loaded the initial copy. Expose the saved draft to callers.
        $proposal->setRelation('draftRevision', $result->draftRevision);
    }

    private function changed(): never
    {
        throw ValidationException::withMessages(['revision' => 'A referência mudou. Confira o atendimento antes de continuar.']);
    }

    private function prices(array $data): array
    {
        return ['items' => array_map(fn ($line) => Arr::only($line, [
            'id', 'pending_key', 'service_id', ...ProposalItem::PRICING_FIELDS, 'unit_price', 'quantity', 'discount', 'line_total',
        ]), $data['items'])];
    }

    private function save(User $actor, ServiceCase $case, string $action, int $baseId, array $before = [], array $after = []): ServiceCase
    {
        $case->version++;
        $case->save();
        $this->audit->current($actor, 'service_case.'.$action, 'service_case', $case->id, $before, $after + ['version' => $case->version, 'base' => $baseId], customerId: $case->customer_id);

        return $case;
    }
}
