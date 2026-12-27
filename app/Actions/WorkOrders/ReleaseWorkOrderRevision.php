<?php

namespace App\Actions\WorkOrders;

use App\Models\OperationalAuthorization;
use App\Models\ServiceCase;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevision;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Executions\RevisionCoverage;
use App\Services\ServiceCases\EquipmentMode;
use App\Services\Tenancy\TenantContext;
use App\Services\WorkOrders\CommercialReleaseGuard;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class ReleaseWorkOrderRevision
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit, private ResolvePlanning $planning, private ManageWorkOrderRevisions $revisions, private RevisionCoverage $coverage, private ResolveRevisionDiscrepancies $reconcile, private CommercialReleaseGuard $commercial) {}

    public function execute(User $actor, WorkOrder $record, int $revisionId, string $fingerprint, array $authorization): WorkOrderRevision
    {
        return $this->transaction->run(function () use ($actor, $record, $revisionId, $fingerprint, $authorization) {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('releaseRevision', $order);
            $revision = $order->revisions()->lockForUpdate()->findOrFail($revisionId);
            if ($revision->revision_no > 0 && in_array($revision->status, ['released', 'superseded'], true)) {
                return $revision;
            }
            if (ServiceCase::enabled() && ServiceCase::whereWorkOrderId($order->id)->whereNotNull('planning_changes')->exists()) {
                throw ValidationException::withMessages(['revision' => 'Confira as alterações pendentes no atendimento antes da liberação.']);
            }
            $revision = $this->revisions->lockDraft($order, $revisionId, $fingerprint);
            $acceptance = $this->commercial->revision($order, $revision);
            $base = $order->releasedRevision()->where('status', 'released')->lockForUpdate()->firstOrFail();
            $plan = $this->revisions->snapshot($revision, $this->planning->execute($revision->planningData(), true, $revision));
            // A change in referenced master data after the draft was saved also requires a new review.
            if ($this->canonical($plan) !== $this->canonical($revision->preview_snapshot)) {
                throw ValidationException::withMessages(['revision' => 'Os dados da conferência mudaram. Salve o rascunho novamente e revise o comparativo.']);
            }
            if ($acceptance) {
                $data = $this->commercial->authorization($acceptance);
            } else {
                $data = Validator::make($authorization, ['authorized_by_name' => 'required|string|max:255', 'occurred_at' => 'required|date_format:Y-m-d H:i:s', 'method' => ['required', Rule::in(array_keys(ReleaseWorkOrder::METHODS))], 'reference' => 'required|string|max:255'])->validate();
                $occurred = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $data['occurred_at'], $this->context->tenant()->timezone);
                if ($occurred->isFuture() || $occurred->format('Y-m-d H:i:s') !== $data['occurred_at'] || $occurred->utc()->year < 1000) {
                    throw ValidationException::withMessages(['occurred_at' => 'Informe uma data válida de autorização já ocorrida.']);
                }
                $data['occurred_at'] = $occurred->utc();
            }
            $member = $this->context->membership()->id;
            $approval = OperationalAuthorization::query()->create($data + [
                'work_order_id' => $order->id, 'work_order_revision_id' => $revision->id, 'customer_id' => $order->customer_id,
                'kind' => $acceptance ? 'proposal_acceptance' : 'revision_release', 'decision' => 'authorized', 'scope' => $revision->scope, 'recorded_by_membership_id' => $member,
            ]);
            $differences = $revision->discrepancyLinks()->with(['discrepancy.latestEvent.authorization', 'discrepancy.plannedItem', 'discrepancy.executionItem'])->get()->pluck('discrepancy');
            foreach ($revision->items as $i => $item) {
                $item->classification_hint = $plan['items'][$i]['classification_hint'];
                $item->planning_snapshot = $plan['items'][$i];
                $item->save();
            }
            $this->coverage->inherit($revision, $base, $differences);
            EquipmentMode::assertRevision($base, $revision);
            $now = now('UTC');
            $revision->snapshot = $plan + ['work_order_id' => $order->id, 'revision_no' => $revision->revision_no, 'origin' => $order->origin, 'number' => $order->number->display_number,
                'released_at' => $now->toIso8601String(), 'released_by' => $actor->name, 'released_by_membership_id' => $member, 'authorization' => $approval->attributesToArray(),
                'base_revision_id' => $base->id, 'commercial_acceptance_id' => $acceptance?->id, 'change_reason' => $revision->change_reason, 'discrepancy_ids' => $differences->pluck('id')->all(),
                'discrepancy_assessment_ids' => $differences->mapWithKeys(fn ($difference) => [$difference->id => $difference->latestEvent?->id])->all()];
            $revision->released_by_membership_id = $member;
            $revision->released_at = $now;
            $revision->status = 'released';
            throw_unless(WorkOrderRevision::query()->whereKey($base->id)->supersedeRevision() === 1, AuthorizationException::class);
            $revision->save();
            throw_unless(WorkOrder::query()->adoptRevision($revision, $base->id) === 1, AuthorizationException::class);
            $resolved = $this->reconcile->execute($actor, $revision, $differences);
            $this->audit->current($actor, 'operational_authorization.recorded', 'operational_authorization', $approval->id, after: $approval->attributesToArray(), customerId: $order->customer_id);
            app(GenerateOrderPdf::class)->schedule($actor, $revision);
            $this->audit->current($actor, 'work_order_revision.released', 'work_order_revision', $revision->id, ['status' => 'draft'], ['status' => 'released', 'base_revision_id' => $base->id, 'authorization_id' => $approval->id, 'resolved_discrepancy_ids' => $resolved, 'planning_hash' => $fingerprint], customerId: $order->customer_id);

            return $revision->refresh();
        });
    }

    private function canonical(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }
        foreach ($data as &$value) {
            if (is_array($value)) {
                $value = $this->canonical($value);
            }
        }

        return $data;
    }
}
