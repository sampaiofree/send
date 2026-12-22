<?php

namespace App\Actions\ServiceCases;

use App\Actions\Proposals\CreateProposalRevision;
use App\Actions\Proposals\ResolveProposalDraft;
use App\Actions\Proposals\SaveProposalDraft;
use App\Actions\WorkOrders\ManageWorkOrderRevisions;
use App\Models\ProposalItem;
use App\Models\ServiceCase;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\ServiceCases\CaseImpact;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class EditCase
{
    public function __construct(private AuthorizationTransaction $transaction, private ActivityRecorder $audit) {}

    private function lock(User $actor, int $id, int $version, bool $commercial): ServiceCase
    {
        $case = ServiceCase::query()->lockForUpdate()->findOrFail($id);
        $document = $commercial ? $case->proposal : $case->workOrder;
        abort_unless($document, 403);
        Gate::forUser($actor)->authorize('revise', $document);
        if ($case->version !== $version || $document->draftRevision()->exists()) {
            throw ValidationException::withMessages(['revision' => 'O atendimento mudou ou já há um rascunho. Reabra a ficha para conferir.']);
        }

        return $case;
    }

    public function commercial(User $actor, int $id, int $version, int $baseId, array $data): ServiceCase
    {
        return $this->transaction->run(function () use ($actor, $id, $version, $baseId, $data) {
            $case = $this->lock($actor, $id, $version, true);
            $base = $case->proposal->currentRevision;
            if ($base->id !== $baseId) {
                $this->changed();
            }
            $resolved = app(ResolveProposalDraft::class)->execute($data);
            abort_unless($resolved['customer_id'] === $case->customer_id, 403);
            $items = $base->items->keyBy('id');
            $working = $resolved['revision'];
            foreach ($resolved['items'] as $i => $line) {
                if (filled($line['id'] ?? null)) {
                    $item = $items->pull($line['id']);
                    if (! $item) {
                        throw ValidationException::withMessages(["items.$i.service_id" => 'Confira o item da revisão original.']);
                    }
                    $line['line_no'] = $item->line_no;
                    if ($line['service_id'] === $item->service_id) {
                        $line['classification_hint'] = $item->classification_hint;
                    }
                }
                $working['items'][] = $line;
            }
            $diff = CaseImpact::compare(CaseImpact::commercial($base), $working);
            $case->commercial_changes = $diff ? ['base' => $baseId, 'data' => $working] : null;

            return $this->save($actor, $case, 'commercial', $baseId);
        });
    }

    public function planning(User $actor, int $id, int $version, int $baseId, array $data): ServiceCase
    {
        return $this->transaction->run(function () use ($actor, $id, $version, $baseId, $data) {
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
                abort_unless($case->tenant->memberships()->where('status', 'active')->whereNull('disabled_at')->whereKey($changes['coordinator_membership_id'])->exists(), 403);
            }
            $case->planning_changes = CaseImpact::fields($original, $changes, CaseImpact::PLAN) ? ['base' => $baseId, 'data' => $changes] : null;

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
                $proposal = $case->proposal;
                if ($proposal->current_revision_id !== $changes['base']) {
                    $this->changed();
                }
                $case->commercial_changes = null;
                $case->save();
                $draft = app(CreateProposalRevision::class)->execute($actor, $proposal, $changes['base'], $reason);
                $items = $draft->items->keyBy('line_no');
                $nextLine = $items->max('line_no') + 1;
                $expected = $data;
                foreach ($data['items'] as $index => $item) {
                    $expected['items'][$index]['line_no'] ??= $nextLine++;
                    $data['items'][$index] = Arr::only($item, [...ProposalItem::FIELDS, 'mode_override']) + ['id' => isset($item['line_no']) ? $items->get($item['line_no'])->id : null];
                }
                $proposal->refresh();
                $result = app(SaveProposalDraft::class)->execute($actor, ['customer_id' => $case->customer_id] + $data, $proposal, $proposal->fingerprint());
                if (CaseImpact::compare(CaseImpact::commercial($result->draftRevision), $expected)) {
                    $this->changed();
                }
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

    private function changed(): never
    {
        throw ValidationException::withMessages(['revision' => 'A referência mudou. Confira o atendimento antes de continuar.']);
    }

    private function save(User $actor, ServiceCase $case, string $action, int $baseId): ServiceCase
    {
        $case->version++;
        $case->save();
        $this->audit->current($actor, 'service_case.'.$action, 'service_case', $case->id, after: ['version' => $case->version, 'base' => $baseId], customerId: $case->customer_id);

        return $case;
    }
}
