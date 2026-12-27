<?php

namespace App\Actions\Executions;

use App\Actions\Certificates\SaveCertificateDraft;
use App\Actions\ServiceCases\ItemEquipment;
use App\Enums\ExecutionDiscrepancyKind;
use App\Enums\ExecutionItemStatus;
use App\Enums\PermissionKey;
use App\Enums\ServiceExecutionMode;
use App\Enums\ServiceExecutionStatus;
use App\Models\Asset;
use App\Models\Service;
use App\Models\ServiceExecutionItem;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Executions\CommercialNotices;
use App\Services\Executions\PlannedItemProgress;
use App\Services\Executions\RevisionCoverage;
use App\Services\Interventions\NextIntervention;
use App\Services\Locations\ExecutionLocation;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class RecordExecutionItem
{
    public const TECHNICAL_FIELDS = [
        'procedure' => 'Procedimento utilizado',
        'conditions' => 'Condições ambientais',
        'results' => 'Resultados e unidades',
        'standards' => 'Padrões utilizados',
        'notes' => 'Observações técnicas',
    ];

    public function __construct(
        private AuthorizationTransaction $transaction,
        private TenantContext $context,
        private ActivityRecorder $audit,
        private RecordServiceExecution $attendances,
        private NextIntervention $nextIntervention,
        private PlannedItemProgress $progress,
        private RevisionCoverage $revisionCoverage,
    ) {}

    public function create(User $actor, WorkOrder $record, string $key, array $input): ServiceExecutionItem
    {
        return $this->transaction->run(function () use ($actor, $record, $key, $input) {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('recordExecution', $order);
            Validator::make(['key' => $key], ['key' => 'required|uuid'])->validate();
            $member = $this->context->membership()->id;
            if ($existing = ServiceExecutionItem::query()->where('registration_key', $key)->first()) {
                abort_unless($existing->work_order_id === $order->id && $existing->created_by_membership_id === $member, 403);
                Gate::forUser($actor)->authorize('record', $existing);

                return $existing;
            }
            $data = Validator::make($input, [
                'tenant_id' => 'missing', 'customer_id' => 'missing', 'work_order_id' => 'missing',
                'reference_work_order_revision_id' => 'missing',
                'service_execution_id' => 'missing',
                'responsible_membership_id' => 'nullable|integer|min:1',
                'planned_item_id' => 'nullable|integer|min:1',
                'service_id' => 'required|integer|min:1',
                'asset_id' => 'nullable|integer|min:1',
                'repeated_from_item_id' => 'nullable|integer|min:1',
                'quantity' => ['required', 'regex:/^[0-9]{1,9}(\.[0-9]{1,3})?$/D', 'numeric', 'gt:0'],
                'mode' => 'required|in:field,laboratory',
                'customer_location_id' => 'nullable|integer|min:1',
                'location_name' => 'nullable|string|max:255', 'location_kind' => 'nullable|in:own_laboratory,customer_location,other',
                'additional' => 'boolean',
                'corrects_item_id' => 'nullable|integer|min:1',
                'difference_reason' => 'nullable|string|max:10000',
            ])->validate();
            $state = $this->state($input);
            if ((int) ($data['responsible_membership_id'] ?? $member) !== $member) {
                // Legacy planning can designate a technician, never record work on their behalf.
                Gate::forUser($actor)->authorize(PermissionKey::WorkOrdersAssign->value);
                throw_unless($state['status'] === ExecutionItemStatus::Pending && ! collect($input['technical'] ?? [])->contains(fn ($value) => filled($value)) && empty($input['document']) && blank($input['notes'] ?? null), AuthorizationException::class);
            }
            $additional = (bool) ($data['additional'] ?? false);
            $ownsLink = false;
            $revision = $order->releasedRevision()->where('status', 'released')->lockForUpdate()->firstOrFail();
            $planned = filled($data['planned_item_id'] ?? null) ? $revision->items()->with(['executionItems', 'carriedExecutions', 'equipmentLinks'])->find($data['planned_item_id']) : null;
            if (filled($data['planned_item_id'] ?? null) && ! $planned) {
                $this->invalid('planned_item_id', 'Selecione um item da revisão liberada desta OS.');
            }
            $service = Service::query()->with('assetTypeLinks')->find($data['service_id']);
            if (! $service || (! $service->active && $planned?->service_id !== $service->id)) {
                $this->invalid('service_id', 'Selecione um serviço disponível.');
            }
            $asset = filled($data['asset_id'] ?? null) ? Asset::query()->where('customer_id', $order->customer_id)->with('assetType')->lockForUpdate()->find($data['asset_id']) : null;
            if (filled($data['asset_id'] ?? null) && ! $asset) {
                $this->invalid('asset_id', 'Selecione um equipamento deste cliente.');
            }
            if ($asset && bccomp($data['quantity'], '1', 3) !== 0) {
                $this->invalid('quantity', 'Registre uma execução por equipamento.');
            }
            $repeat = filled($data['repeated_from_item_id'] ?? null) ? $order->executionItems()->find($data['repeated_from_item_id']) : null;
            if (filled($data['repeated_from_item_id'] ?? null) && (! $repeat || ! $repeat->status->final() || $repeat->asset_id !== $asset?->id || $repeat->service_id !== $service->id)) {
                $this->invalid('repeated_from_item_id', 'Selecione uma ocorrência finalizada do mesmo equipamento e serviço.');
            }
            if ($repeat && ($repeat->status === ExecutionItemStatus::Cancelled || $order->executionItems()->where('repeated_from_item_id', $repeat->id)->where('status', '!=', 'cancelled')->exists())) {
                $this->invalid('repeated_from_item_id', 'Selecione a última ocorrência elegível da sequência.');
            }
            if ($repeat && blank($data['difference_reason'] ?? null)) {
                $this->invalid('difference_reason', 'Informe o motivo da repetição.');
            }
            if ($repeat && $planned?->id !== $this->revisionCoverage->lineForRepeat($revision, $repeat)?->id) {
                $this->invalid('planned_item_id', 'Mantenha a origem da ocorrência que será repetida.');
            }

            // A generic forecast can be consumed by multiple identified assets.
            if ($additional && ($planned || $repeat)) {
                $this->invalid('planned_item_id', 'Registre o adicional separadamente da vaga contratada.');
            }
            if (! $planned && ! $repeat && ! $additional) {
                $candidates = $revision->items()->where('service_id', $service->id)->with(['executionItems', 'carriedExecutions', 'equipmentLinks'])->get()
                    ->filter(fn ($line) => $this->progress->matches($line, $service->id, $asset?->id, $asset?->asset_type_id)
                        && (! $asset || $line->equipmentLinks->contains('asset_id', $asset->id) || $line->equipmentLinks->count() < (int) $line->quantity)
                        && bccomp($this->progress->calculate($line, $line->coveredExecutions())['available'], $data['quantity'], 3) >= 0);
                if ($candidates->count() > 1) {
                    $this->invalid('planned_item_id', 'Há mais de uma previsão correspondente. Selecione sua origem.');
                }
                $planned = $candidates->first();
            }
            $requiresEquipment = $planned?->service_id === $service->id ? $planned->requiresEquipment() : $service->requires_asset;
            if ($requiresEquipment && ! $asset && $state['status'] !== ExecutionItemStatus::NotPerformed) {
                $this->invalid('asset_id', 'Identifique o equipamento para registrar este serviço.');
            }
            if (! $asset && $requiresEquipment && ! preg_match('/^\d+(\.0+)?$/D', $data['quantity'])) {
                $this->invalid('quantity', 'Informe uma quantidade inteira de equipamentos.');
            }
            if ($asset && ! $repeat && $order->executionItems()->where('asset_id', $asset->id)->where('service_id', $service->id)->where('status', '!=', 'cancelled')->exists()) {
                $this->invalid('asset_id', 'Já existe uma ocorrência deste equipamento e serviço na OS. Abra a ocorrência ou registre uma repetição.');
            }
            $conflicts = $asset && $state['status'] === ExecutionItemStatus::InProgress ? app(ManageExecutionItem::class)->confirm($asset->id, $input) : [];
            $differences = [];
            if (! $planned) {
                $differences[] = 'additional';
            }
            if ($planned && $planned->service_id !== $service->id) {
                $differences[] = 'service_change';
            }
            if ($planned && $asset && (($planned->asset_id && $planned->asset_id !== $asset->id) || ($planned->asset_type_id && $planned->asset_type_id !== $asset->asset_type_id))) {
                $differences[] = 'substitution';
            }
            if ($state['status'] === ExecutionItemStatus::InProgress && in_array($planned?->classification_hint, ['accredited', 'non_accredited'], true)) {
                $state['classification'] ??= $planned->classification_hint;
                if ($state['classification'] !== $planned->classification_hint) {
                    $differences[] = 'other';
                }
            }
            $quantityDifference = null;
            if ($planned) {
                $prospective = new ServiceExecutionItem($state + [
                    'service_id' => $service->id, 'asset_id' => $asset?->id, 'asset_snapshot' => $asset?->only('asset_type_id'),
                    'repeated_from_item_id' => $repeat?->id, 'quantity' => $data['quantity'],
                ]);
                $this->progress->loadDestinations(collect([$planned]));
                $before = $this->progress->calculate($planned, $planned->coveredExecutions());
                $after = $this->progress->calculate($planned, $planned->coveredExecutions(), $prospective);
                if (bccomp(bcsub($after['allocated'], $before['allocated'], 3), $before['available'], 3) > 0 && bccomp($before['disposed'], '0', 3) > 0) {
                    $this->invalid('planned_item_id', 'A vaga tem destinação final. Concilie o saldo antes de iniciar.');
                }
                if (bccomp($after['allocated'], $before['allocated'], 3) > 0 && bccomp($after['allocated'], $planned->quantity, 3) > 0) {
                    $differences[] = 'quantity_change';
                    $quantityDifference = ['expected' => $planned->quantity, 'actual' => $after['allocated']];
                }
            }
            if (($asset && ! $service->acceptsAssetType($asset->asset_type_id)) || ($service->execution_modes !== ServiceExecutionMode::Both && $service->execution_modes->value !== $data['mode'])
                || ($planned && $planned->planned_mode !== $data['mode'])) {
                $differences[] = 'other';
            }
            if ($planned && $asset && ! $planned->asset_id && $state['status'] !== ExecutionItemStatus::NotPerformed && ! $differences) {
                $linked = $planned->equipmentLinks()->lockForUpdate()->pluck('asset_id');
                if (! $linked->contains($asset->id)) {
                    if ($linked->count() >= (int) $planned->quantity) {
                        $differences[] = 'substitution';
                    } else {
                        $ownsLink = true;
                        ItemEquipment::add($planned, [$asset->id], 'execution', 'asset_id');
                    }
                }
            }
            if ($repeat) {
                $inherited = $repeat->discrepancies()->where('status', '!=', 'resolved')->whereNotIn('kind', ['not_performed', 'not_found'])->get()->keyBy('kind');
                $differences = [...$differences, ...$inherited->keys()->all()];
                if (! $quantityDifference && ($previousQuantity = $inherited->get('quantity_change'))) {
                    $quantityDifference = ['expected' => $previousQuantity->expected_quantity, 'actual' => $previousQuantity->actual_quantity];
                }
            }
            if ($state['status'] === ExecutionItemStatus::InProgress && ! $repeat && ! $additional && (! $planned || $quantityDifference)) {
                $this->invalid('planned_item_id', 'Sem saldo compatível. Confirme o serviço adicional ou corrija a seleção.');
            }
            if ($differences && blank($data['difference_reason'] ?? null)) {
                $this->invalid('difference_reason', 'Informe o motivo da diferença em relação ao planejamento ou catálogo.');
            }

            // Context is persisted with each service occurrence. No explicit grouping is required.
            $attendance = $this->attendances->create($actor, $order, $key, [
                'mode' => $data['mode'], 'responsible_membership_id' => $data['responsible_membership_id'] ?? $member,
                'customer_location_id' => $data['customer_location_id'] ?? null, 'location_name' => $data['location_name'] ?? null, 'location_kind' => $data['location_kind'] ?? null,
                'started_at' => $input['started_at'] ?? null,
                'ended_at' => $state['status']->final() ? ($input['ended_at'] ?? null) : null,
            ]);

            $plannedLocation = $planned?->planning_snapshot['location'] ?? null;
            if ($planned && ExecutionLocation::differs($plannedLocation, $attendance->location_snapshot)) {
                if (blank($data['difference_reason'] ?? null)) {
                    $this->invalid('difference_reason', 'Justifique a diferença entre o local planejado e o efetivo.');
                }
                $differences[] = 'location_change';
            }

            $item = ServiceExecutionItem::query()->create($state + [
                'customer_id' => $order->customer_id, 'work_order_id' => $order->id, 'service_execution_id' => $attendance->id,
                'reference_work_order_revision_id' => $revision->id, 'planned_item_id' => $planned?->id, 'service_id' => $service->id,
                'asset_id' => $asset?->id, 'responsible_membership_id' => $attendance->responsible_membership_id, 'repeated_from_item_id' => $repeat?->id,
                'quantity' => $data['quantity'], 'requires_document' => $service->requires_document, 'requires_technical_approval' => $service->requires_technical_approval,
                'asset_snapshot' => $asset ? ManageExecutionItem::snapshot($asset, $order) : null, 'owns_equipment_link' => $ownsLink,
                'service_snapshot' => ['requires_asset' => $requiresEquipment] + $service->only('id', 'code', 'name', 'billing_unit', 'recurrence_value', 'recurrence_unit', 'recurrence_source'),
                'location_snapshot' => $attendance->location_snapshot, 'created_by_membership_id' => $member, 'registration_key' => $key,
            ]);
            if ($repeat || $conflicts) {
                $this->audit->current($actor, 'service_execution_item.confirmed', 'service_execution_item', $item->id, after: ['work_order_id' => $order->id, 'confirmed_conflicts' => $conflicts, 'repeated_from_item_id' => $repeat?->id, 'reason' => $data['difference_reason'] ?? null], customerId: $item->customer_id);
            }
            foreach (array_unique($differences) as $kind) {
                $this->flag($actor, $item, $kind, $data['difference_reason'], $kind === 'quantity_change' ? $quantityDifference : null, commercialOnly: $additional && ! $repeat && in_array($kind, ['additional', 'quantity_change'], true));
            }
            if (filled($data['corrects_item_id'] ?? null)) {
                $cancelled = $order->executionItems()->where('status', ExecutionItemStatus::Cancelled->value)
                    ->where('service_id', $item->service_id)->where('planned_item_id', $item->planned_item_id)->find($data['corrects_item_id']);
                if (! $cancelled || $repeat || $item->status !== ExecutionItemStatus::InProgress) {
                    $this->invalid('planned_item_id', 'Confira o serviço da ocorrência cancelada antes de iniciar a correção.');
                }
                $this->audit->current($actor, 'service_execution_item.correction_started', 'service_execution_item', $item->id, after: ['work_order_id' => $order->id, 'corrects_item_id' => $cancelled->id], customerId: $item->customer_id);
            }
            $this->finishSave($actor, $order, $item, $input);

            return $item->refresh();
        });
    }

    public function update(User $actor, ServiceExecutionItem $record, string $fingerprint, array $input): ServiceExecutionItem
    {
        return $this->transaction->run(function () use ($actor, $record, $fingerprint, $input) {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->work_order_id);
            $item = $order->executionItems()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('record', $item);
            if (! hash_equals($this->fingerprint($item), $fingerprint)) {
                $this->invalid('status', 'O responsável mudou. Atualize a ficha para consultar a versão atual.');
            }
            $state = $this->state($input);
            if ($item->status === ExecutionItemStatus::Pending && $state['status'] === ExecutionItemStatus::InProgress && $item->asset_id) {
                $conflicts = app(ManageExecutionItem::class)->confirm($item->asset_id, $input, $item->id);
                if ($conflicts) {
                    $this->audit->current($actor, 'service_execution_item.confirmed', 'service_execution_item', $item->id, after: ['work_order_id' => $order->id, 'confirmed_conflicts' => $conflicts], customerId: $item->customer_id);
                }
            }
            if (($item->status->final() && $state['status'] !== $item->status)
                || ($item->status === ExecutionItemStatus::InProgress && $state['status'] === ExecutionItemStatus::Pending)) {
                $this->invalid('status', 'Esta transição não é permitida. Registre uma nova ocorrência para refazer o serviço.');
            }
            if (($item->service_snapshot['requires_asset'] ?? false) && ! $item->asset_id && $state['status'] !== ExecutionItemStatus::NotPerformed) {
                $this->invalid('status', 'Este registro de ausência não possui equipamento identificado.');
            }
            if ($item->status === ExecutionItemStatus::InProgress && in_array($item->plannedItem?->classification_hint, ['accredited', 'non_accredited'], true)) {
                $state['classification'] ??= $item->classification ?? $item->plannedItem->classification_hint;
                if ($state['classification'] !== $item->classification && $state['classification'] !== $item->plannedItem->classification_hint) {
                    $reason = Validator::make($input, ['difference_reason' => 'required|string|max:10000'])->validate()['difference_reason'];
                    $this->flag($actor, $item, 'other', $reason);
                }
            }
            if ($item->status === ExecutionItemStatus::InProgress && $state['status'] === ExecutionItemStatus::Performed) {
                if (! $state['ended_at']) {
                    $this->invalid('ended_at', 'Informe o término real do serviço.');
                }
                if ($item->requires_document && ! $state['classification']) {
                    $this->invalid('classification', 'Confirme a classificação efetiva do serviço.');
                }
            }
            if ($item->status === ExecutionItemStatus::Performed && $item->certificates()->exists()) {
                // A technical amendment may not rewrite the identity or dates of a drafted service.
                $this->saveTechnical($actor, $item, $input);

                return $item->refresh();
            }
            $before = $item->only(array_keys($state));
            $item->fill($state);
            if ($item->isDirty()) {
                $item->save();
                $this->audit->current($actor, 'service_execution_item.updated', 'service_execution_item', $item->id, $before, $item->only(array_keys($state)), customerId: $item->customer_id);
            }
            $this->finishSave($actor, $order, $item, $input);

            return $item->refresh();
        });
    }

    public function fingerprint(ServiceExecutionItem $item): string
    {
        return hash('sha256', json_encode($item->getRawOriginal(), JSON_THROW_ON_ERROR));
    }

    private function state(array $input): array
    {
        $data = Validator::make($input, [
            'status' => ['required', Rule::enum(ExecutionItemStatus::class)],
            'classification' => 'nullable|in:accredited,non_accredited',
            'performed_on' => 'nullable|date_format:Y-m-d',
            'started_at' => 'nullable|date_format:Y-m-d H:i:s',
            'ended_at' => 'nullable|date_format:Y-m-d H:i:s',
            'non_execution_reason' => 'nullable|string|max:10000', 'notes' => 'nullable|string|max:10000',
            'non_execution_kind' => 'nullable|in:not_found,not_performed',
        ])->validate();
        $status = $data['status'] instanceof ExecutionItemStatus ? $data['status'] : ExecutionItemStatus::from($data['status']);
        if ($status === ExecutionItemStatus::Cancelled) {
            $this->invalid('status', 'Use a ação de cancelamento por engano.');
        }
        $started = $this->date($data['started_at'] ?? null, 'started_at');
        $ended = $this->date($data['ended_at'] ?? null, 'ended_at');
        $performed = $data['performed_on'] ?? null;
        if ($performed && $performed > now($this->context->tenant()->timezone)->toDateString()) {
            $this->invalid('performed_on', 'Informe uma data real já ocorrida.');
        }
        if ($status === ExecutionItemStatus::Performed && ! $performed) {
            $this->invalid('performed_on', 'Informe a data real do serviço executado.');
        }
        if ($status === ExecutionItemStatus::InProgress && ! $started) {
            $this->invalid('started_at', 'Informe o início real do serviço em execução.');
        }
        if ($status === ExecutionItemStatus::Pending && ($started || $ended || $performed)) {
            $this->invalid('status', 'Selecione a situação correspondente às datas reais.');
        }
        if ($ended && (! $started || $ended->lessThan($started))) {
            $this->invalid('ended_at', 'O término deve ocorrer a partir do início real.');
        }
        if (in_array($status, [ExecutionItemStatus::NotPerformed, ExecutionItemStatus::Interrupted], true) && blank($data['non_execution_reason'] ?? null)) {
            $this->invalid('non_execution_reason', 'Informe o motivo da não execução ou interrupção.');
        }
        if (($data['non_execution_kind'] ?? null) === 'not_found' && $status !== ExecutionItemStatus::NotPerformed) {
            $this->invalid('non_execution_kind', 'Registre a ausência do equipamento na situação Não realizado.');
        }

        return [
            'status' => $status, 'classification' => $data['classification'] ?? null, 'performed_on' => $performed,
            'started_at' => $started, 'ended_at' => $ended, 'non_execution_reason' => $data['non_execution_reason'] ?? null, 'notes' => $data['notes'] ?? null,
        ];
    }

    private function date(?string $value, string $field): ?CarbonImmutable
    {
        if (! $value) {
            return null;
        }
        $date = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $value, $this->context->tenant()->timezone);
        if (! $date || $date->format('Y-m-d H:i:s') !== $value || $date->isFuture() || $date->utc()->year < 1000) {
            $this->invalid($field, 'Informe uma data e hora reais, sem horário futuro.');
        }

        return $date->utc();
    }

    private function flag(User $actor, ServiceExecutionItem $item, string $kind, string $reason, ?array $quantityDifference = null, bool $commercialOnly = false): void
    {
        $key = hash('sha256', $item->id.':'.$kind);
        $discrepancy = $item->discrepancies()->firstOrCreate(['dedupe_key' => $key], [
            'commercial_addition' => $commercialOnly && in_array($kind, ['additional', 'quantity_change'], true),
            'customer_id' => $item->customer_id, 'work_order_id' => $item->work_order_id, 'reference_revision_id' => $item->reference_work_order_revision_id,
            'planned_item_id' => $item->planned_item_id, 'kind' => $kind, 'description' => $reason, 'detected_at' => now('UTC'),
            'detected_by_membership_id' => $this->context->membership()->id,
            'expected_quantity' => $quantityDifference['expected'] ?? null, 'actual_quantity' => $quantityDifference['actual'] ?? $item->quantity,
        ]);
        if ($discrepancy->wasRecentlyCreated) {
            if ($discrepancy->commercial_addition) {
                DB::afterCommit(function () use ($discrepancy) {
                    try {
                        app(CommercialNotices::class)->deliver($discrepancy->id);
                    } catch (\Throwable $failure) {
                        report($failure);
                    }
                });
            }
            $this->audit->current($actor, 'execution_discrepancy.detected', 'execution_discrepancy', $discrepancy->id,
                after: $discrepancy->only('commercial_addition', 'kind', 'work_order_id', 'planned_item_id', 'execution_item_id', 'expected_quantity', 'actual_quantity'), customerId: $item->customer_id);
        }
    }

    private function finishSave(User $actor, WorkOrder $order, ServiceExecutionItem $item, array $input): void
    {
        if ($item->wasRecentlyCreated) {
            $this->audit->current($actor, 'service_execution_item.recorded', 'service_execution_item', $item->id,
                after: $item->only('work_order_id', 'service_execution_id', 'planned_item_id', 'asset_id', 'service_id', 'status'), customerId: $item->customer_id);
        }
        if (in_array($item->status, [ExecutionItemStatus::NotPerformed, ExecutionItemStatus::Interrupted], true)) {
            $existing = $item->discrepancies()->whereIn('kind', ['not_found', 'not_performed'])->first();
            $kind = filled($input['non_execution_kind'] ?? null) ? $input['non_execution_kind'] : ($existing?->kind ?? ExecutionDiscrepancyKind::NotPerformed->value);
            if ($existing && $existing->kind !== $kind) {
                $this->invalid('non_execution_kind', 'A natureza da ocorrência já registrada deve ser preservada.');
            }
            $this->flag($actor, $item, $kind, $item->non_execution_reason);
        }
        if ($item->started_at && $item->execution->status === ServiceExecutionStatus::Open) {
            $this->attendances->transition($actor, $item->execution, ServiceExecutionStatus::InProgress, $item->started_at->setTimezone($this->context->tenant()->timezone)->format('Y-m-d H:i:s'));
        }
        if ($order->newQuery()->whereKey($order->id)->markInProgress()) {
            $this->audit->current($actor, 'work_order.execution_started', 'work_order', $order->id, ['operational_status' => 'open'], ['operational_status' => 'in_progress'], customerId: $order->customer_id);
        }
        $this->saveTechnical($actor, $item, $input);
    }

    private function saveTechnical(User $actor, ServiceExecutionItem $item, array $input): void
    {
        $previous = $item->currentTechnicalRecord;
        $previousDue = $previous?->data['next_intervention'] ?? [];
        $due = $this->nextIntervention->forExecution($item, $input, $previousDue);
        if (! isset($input['document']) && ! array_key_exists('technical', $input) && $due === [] && $previousDue === []) {
            return;
        }
        $fields = array_keys(self::TECHNICAL_FIELDS);
        $rules = array_fill_keys(array_map(fn ($field) => 'technical.'.$field, $fields), 'nullable|string|max:20000');
        $data = Validator::make($input, ['technical' => ['array:'.implode(',', $fields)], 'change_reason' => 'nullable|string|max:10000'] + $rules)->validate();
        $technical = $data['technical'] ?? $previous?->data ?? [];
        $content = array_filter(Arr::only($technical, $fields), fn ($value) => filled($value));
        if ($due !== []) {
            $content['next_intervention'] = $due;
        }
        $document = $previous?->data['document'] ?? [];
        $measurements = app(ExecutionDocument::class);
        if (isset($input['document']) && $measurements->supports($item)) {
            $values = $measurements->measurements($item, Validator::make($input, ['document' => 'array'])->validate()['document']);
            if ($values || $document) {
                $document['technical'] = $values;
            }
        }
        if ($document) {
            $content['document'] = $document;
        }
        ksort($content);
        $hash = hash('sha256', json_encode($content, JSON_THROW_ON_ERROR));
        if ((! $previous && $content === []) || $previous?->content_hash === $hash) {
            return;
        }
        $hasDraft = $item->status === ExecutionItemStatus::Performed && ! $item->wasRecentlyCreated && ! $item->wasChanged('status') && $item->certificates()->exists();
        if (($hasDraft || ($previous && $item->status->final() && ! $item->wasChanged('status'))) && blank($data['change_reason'] ?? null)) {
            $this->invalid('change_reason', 'Informe o motivo da nova versão do registro técnico.');
        }
        $record = $item->technicalRecords()->create([
            'customer_id' => $item->customer_id, 'version_no' => ($previous?->version_no ?? 0) + 1,
            'data' => $content, 'content_hash' => $hash, 'created_by_membership_id' => $this->context->membership()->id, 'change_reason' => $data['change_reason'] ?? null,
        ]);
        $item->current_technical_record_id = $record->id;
        $item->save();
        if ($hasDraft) {
            app(SaveCertificateDraft::class)->synchronizeTechnicalRecord($actor, $item->refresh(), $previous);
        }
        $after = ['execution_item_id' => $item->id, 'version_no' => $record->version_no, 'content_hash' => $hash];
        if (! $item->requires_document && $item->asset_id && $item->status === ExecutionItemStatus::Performed && isset($due['next_due_date'])) {
            $after['due_record_id'] = $item->dueRecords()->create(NextIntervention::fields($due) + [
                'customer_id' => $item->customer_id, 'asset_id' => $item->asset_id, 'service_id' => $item->service_id,
                'technical_record_id' => $record->id, 'confirmed_by_membership_id' => $record->created_by_membership_id,
                'confirmed_at' => now('UTC'),
            ])->id;
        }
        $this->audit->current($actor, 'technical_record.saved', 'technical_record', $record->id, after: $after, customerId: $item->customer_id);
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
