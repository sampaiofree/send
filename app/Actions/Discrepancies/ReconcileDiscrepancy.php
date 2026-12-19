<?php

namespace App\Actions\Discrepancies;

use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Actions\WorkOrders\ResolveRevisionDiscrepancies;
use App\Enums\DiscrepancyDecision;
use App\Enums\ExecutionDiscrepancyKind;
use App\Models\DiscrepancyEvent;
use App\Models\ExecutionDiscrepancy;
use App\Models\OperationalAuthorization;
use App\Models\StoredFile;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevisionItem;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Files\PrivateFiles;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ReconcileDiscrepancy
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private TenantContext $context,
        private ActivityRecorder $audit,
        private PrivateFiles $files,
    ) {}

    public function execute(User $actor, WorkOrder $order, int $differenceId, int $expectedEventId, array $input, ?UploadedFile $evidence = null): DiscrepancyEvent
    {
        Gate::forUser($actor)->authorize('reconcile', $order);
        $data = Validator::make($input, [
            'tenant_id' => 'missing', 'customer_id' => 'missing', 'work_order_id' => 'missing',
            'evidence_file_id' => 'missing', 'authorization_id' => 'missing',
            'decision' => ['required', Rule::enum(DiscrepancyDecision::class)],
            'reason' => 'required|string|max:10000',
            'impact' => ['nullable', Rule::in(array_keys(ExecutionDiscrepancy::impactOptions()))],
            'scope' => 'nullable|in:items,whole_order',
            'requires_revision' => 'nullable|boolean', 'requires_commercial_acceptance' => 'nullable|boolean',
            'affected_item_ids' => 'nullable|array', 'affected_item_ids.*' => 'integer|min:1|distinct',
            'matched_planned_item_id' => 'nullable|integer|min:1',
            'authorization_decision' => 'nullable|in:authorized,refused,acknowledged,reuse',
            'authorized_by_name' => 'nullable|string|max:255',
            'authorization_occurred_at' => 'nullable|date_format:Y-m-d H:i:s',
            'authorization_method' => ['nullable', Rule::in(array_keys(ReleaseWorkOrder::METHODS + ['verbal' => 'Registro verbal']))],
            'authorization_scope' => 'nullable|string|max:10000', 'authorization_reference' => 'nullable|string|max:255',
        ])->validate();
        $decision = DiscrepancyDecision::from($data['decision']);
        if ($decision === DiscrepancyDecision::Accept && ! in_array($data['authorization_decision'] ?? null, ['authorized', 'reuse'], true)) {
            $this->invalid('authorization_decision', 'Confirme a autorização efetivamente obtida para aceitar a diferença.');
        }
        if (($data['authorization_decision'] ?? null) === 'reuse' && $decision !== DiscrepancyDecision::Accept) {
            $this->invalid('authorization_decision', 'Utilize a autorização registrada ao aceitar a diferença.');
        }
        if (filled($data['authorization_decision'] ?? null) && $data['authorization_decision'] !== 'reuse') {
            Validator::make($data, [
                'authorized_by_name' => 'required', 'authorization_occurred_at' => 'required',
                'authorization_method' => 'required', 'authorization_scope' => 'required',
                'authorization_reference' => $evidence ? 'nullable' : 'required',
            ])->validate();
            $data['authorization_date'] = $this->authorizationDate($data['authorization_occurred_at']);
        }

        if ($evidence) {
            $event = null;
            $this->files->recordDiscrepancyEvidence($actor, $order, $evidence, function (StoredFile $file) use ($actor, $order, $differenceId, $expectedEventId, $data, $decision, &$event) {
                $event = $this->record($actor, $order, $differenceId, $expectedEventId, $data, $decision, $file);
            });

            return $event;
        }

        return $this->transaction->run(fn () => $this->record($actor, $order, $differenceId, $expectedEventId, $data, $decision));
    }

    private function record(User $actor, WorkOrder $record, int $differenceId, int $expectedEventId, array $data, DiscrepancyDecision $decision, ?StoredFile $file = null): DiscrepancyEvent
    {
        $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->id);
        Gate::forUser($actor)->authorize('reconcile', $order);
        $difference = $order->executionDiscrepancies()->lockForUpdate()->findOrFail($differenceId);
        if ((int) $difference->events()->max('id') !== $expectedEventId) {
            $this->invalid('decision', 'A divergência foi atualizada. Feche e reabra a avaliação para conferir os dados.');
        }
        $reopening = $decision === DiscrepancyDecision::Reopen;
        if (($difference->status === 'resolved') !== $reopening) {
            $this->invalid('decision', 'A situação atual exige uma nova avaliação antes de outra decisão.');
        }
        if ($reopening && filled($data['authorization_decision'] ?? null)) {
            $this->invalid('authorization_decision', 'Registre a autorização na nova avaliação.');
        }
        $impact = $reopening ? $difference->impact : ($data['impact'] ?? null);
        $scope = $reopening ? $difference->scope : ($data['scope'] ?? null);
        Validator::make(['impact' => $impact, 'scope' => $scope] + $data, ['impact' => 'required', 'scope' => 'required'] + ($reopening ? [] : ['requires_revision' => 'required|boolean', 'requires_commercial_acceptance' => 'required|boolean']))->validate();
        $previousEvent = $difference->latestEvent;
        $requiresRevision = $reopening ? $previousEvent->requires_revision : (bool) $data['requires_revision'];
        $requiresCommercialAcceptance = $reopening ? $previousEvent->requires_commercial_acceptance : (bool) $data['requires_commercial_acceptance'];
        if (! $requiresRevision && $difference->revisionLinks()->whereHas('revision', fn ($query) => $query->where('status', 'draft'))->exists()) {
            $this->invalid('requires_revision', 'A divergência está vinculada a uma revisão em elaboração. Mantenha a avaliação ou retire o vínculo do rascunho antes de alterar esta decisão.');
        }
        if ($requiresRevision && in_array($decision, [DiscrepancyDecision::Accept, DiscrepancyDecision::NotPublish], true)) {
            $this->invalid('decision', 'Mantenha a divergência em avaliação até a liberação da revisão necessária da OS.');
        }
        $ids = collect($reopening ? $difference->affectedItems()->pluck('execution_item_id')->all() : ($data['affected_item_ids'] ?? []));
        $ids = $ids->when($difference->execution_item_id, fn ($items) => $items->push($difference->execution_item_id))->map(fn ($id) => (int) $id)->unique()->values();
        if ($scope === 'items' && $ids->isEmpty()) {
            $this->invalid('affected_item_ids', 'Selecione pelo menos uma execução afetada.');
        }
        $items = $order->executionItems()->whereIn('id', $ids)->orderBy('id')->get();
        if ($items->count() !== $ids->count()) {
            $this->invalid('affected_item_ids', 'Selecione somente execuções desta OS.');
        }
        $authorization = null;
        if (($data['authorization_decision'] ?? null) === 'reuse') {
            $source = $difference->events()->whereNotNull('authorization_id')->with('authorization')->latest('id')->first();
            if ($source?->authorization?->decision !== 'authorized' || $source->scope !== $scope
                || ($requiresCommercialAcceptance && ! $source->requires_commercial_acceptance)
                || collect($source->affected_items_snapshot)->pluck('id')->sort()->values()->all() !== $ids->sort()->values()->all()) {
                $this->invalid('authorization_decision', 'A última autorização registrada não cobre esta avaliação. Registre a autorização correspondente ao alcance atual.');
            }
            $authorization = $source->authorization;
        }
        if ($decision === DiscrepancyDecision::Accept && $difference->kind === ExecutionDiscrepancyKind::Additional->value && ($item = $difference->executionItem)) {
            $authorizedAt = $authorization?->occurred_at ?? $data['authorization_date'];
            $prior = $item->started_at ? $authorizedAt->lessThan($item->started_at) : (! $item->performed_on || $authorizedAt->setTimezone($this->context->tenant()->timezone)->toDateString() < $item->performed_on->toDateString());
            if (! $prior) {
                $this->invalid($authorization ? 'authorization_decision' : 'authorization_occurred_at', 'A autorização prévia do adicional precisa ser demonstrada. Registre a data real e mantenha a pendência em avaliação.');
            }
        }
        $matchedPlan = null;
        if (filled($data['matched_planned_item_id'] ?? null)) {
            if ($decision !== DiscrepancyDecision::Accept) {
                $this->invalid('matched_planned_item_id', 'Indique a correspondência ao aceitar a diferença.');
            }
            $matchedPlan = WorkOrderRevisionItem::query()->where('customer_id', $order->customer_id)
                ->where('work_order_revision_id', $difference->reference_revision_id)->find($data['matched_planned_item_id']);
            if (! $matchedPlan) {
                $this->invalid('matched_planned_item_id', 'Selecione um item da revisão de referência desta divergência.');
            }
        }
        $member = $this->context->membership()->id;
        if (filled($data['authorization_decision'] ?? null) && ! $authorization) {
            $authorization = OperationalAuthorization::query()->create([
                'customer_id' => $order->customer_id, 'work_order_id' => $order->id, 'work_order_revision_id' => $difference->reference_revision_id,
                'execution_item_id' => $difference->execution_item_id, 'discrepancy_id' => $difference->id,
                'kind' => 'scope_change', 'decision' => $data['authorization_decision'], 'authorized_by_name' => $data['authorized_by_name'],
                'occurred_at' => $data['authorization_date'], 'method' => $data['authorization_method'], 'scope' => $data['authorization_scope'],
                'reference' => filled($data['authorization_reference'] ?? null) ? $data['authorization_reference'] : Str::limit('Arquivo: '.$file->original_name, 255, ''),
                'evidence_file_id' => $file?->id, 'recorded_by_membership_id' => $member,
            ]);
            $this->audit->current($actor, 'operational_authorization.recorded', 'operational_authorization', $authorization->id, after: $authorization->attributesToArray(), customerId: $order->customer_id);
        }
        $reconciledRevision = null;
        if ($decision === DiscrepancyDecision::Accept && $scope === 'items' && $ids->count() === 1 && $ids->first() === $difference->execution_item_id) {
            $linked = $difference->revisionLinks()->where('work_order_revision_id', $order->current_released_revision_id)->with('revision')->first();
            if ($linked && app(ResolveRevisionDiscrepancies::class)->addresses($linked->revision, $difference)) {
                $reconciledRevision = $linked->revision;
            }
        }
        $resolved = in_array($decision, [DiscrepancyDecision::Accept, DiscrepancyDecision::NotPublish], true);
        $blocking = $decision === DiscrepancyDecision::Accept ? 'non_blocking' : 'blocking';
        $event = $difference->events()->create([
            'customer_id' => $order->customer_id, 'work_order_id' => $order->id, 'reference_revision_id' => $difference->reference_revision_id,
            'actor_membership_id' => $member, 'event_type' => $reopening ? 'reopened' : ($resolved ? 'resolution' : 'assessment'),
            'impact' => $impact, 'scope' => $scope, 'blocking_status' => $blocking,
            'disposition' => $decision === DiscrepancyDecision::Accept ? ($reconciledRevision ? 'revised_order' : 'accepted_without_revision') : ($decision === DiscrepancyDecision::NotPublish ? 'not_publish' : null),
            'reconciled_revision_id' => $reconciledRevision?->id,
            'requires_revision' => $requiresRevision, 'requires_commercial_acceptance' => $requiresCommercialAcceptance,
            'authorization_id' => $authorization?->id, 'evidence_file_id' => $file?->id, 'matched_planned_item_id' => $reconciledRevision ? null : $matchedPlan?->id,
            'reason' => $data['reason'], 'affected_items_snapshot' => $items->map(fn ($item) => [
                'id' => $item->id, 'asset' => $item->asset_snapshot['tag'] ?? $item->asset_snapshot['internal_code'] ?? null,
                'service' => $item->service_snapshot['name'], 'started_at' => $item->started_at?->toIso8601String(), 'performed_on' => $item->performed_on?->toDateString(),
            ])->all(),
        ]);
        $before = $difference->only('impact', 'scope', 'blocking_status', 'status', 'current_resolution_id');
        $projection = ['impact' => $impact, 'scope' => $scope, 'blocking_status' => $blocking, 'status' => $resolved ? 'resolved' : 'in_review', 'current_resolution_id' => $resolved ? $event->id : null];
        $difference->affectedItems()->delete();
        foreach ($items as $item) {
            $difference->affectedItems()->create(['customer_id' => $order->customer_id, 'work_order_id' => $order->id, 'execution_item_id' => $item->id]);
        }
        ExecutionDiscrepancy::query()->whereKey($difference->id)->projectDiscrepancy($projection);
        $this->audit->current($actor, 'execution_discrepancy.'.$event->event_type, 'execution_discrepancy', $difference->id, $before,
            $projection + ['event_id' => $event->id, 'authorization_id' => $authorization?->id, 'affected_item_ids' => $ids->all(), 'reason' => $data['reason']], customerId: $order->customer_id);

        return $event;
    }

    private function authorizationDate(string $value): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $value, $this->context->tenant()->timezone);
        if (! $date || $date->format('Y-m-d H:i:s') !== $value || $date->isFuture() || $date->utc()->year < 1000) {
            $this->invalid('authorization_occurred_at', 'Informe a data e hora reais em que a autorização foi obtida.');
        }

        return $date->utc();
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
