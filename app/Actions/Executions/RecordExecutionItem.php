<?php

namespace App\Actions\Executions;

use App\Enums\ExecutionItemStatus;
use App\Enums\ServiceExecutionMode;
use App\Enums\ServiceExecutionStatus;
use App\Models\Asset;
use App\Models\Service;
use App\Models\ServiceExecutionItem;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevisionItem;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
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
                'service_execution_id' => 'nullable|integer|min:1',
                'planned_item_id' => 'nullable|integer|min:1',
                'service_id' => 'required|integer|min:1',
                'asset_id' => 'nullable|integer|min:1',
                'repeated_from_item_id' => 'nullable|integer|min:1',
                'quantity' => ['required', 'regex:/^[0-9]{1,9}(\.[0-9]{1,3})?$/D', 'numeric', 'gt:0'],
                'mode' => 'required|in:field,laboratory',
                'customer_location_id' => 'nullable|integer|min:1',
                'location_name' => 'nullable|string|max:255',
                'difference_reason' => 'nullable|string|max:10000',
            ])->validate();
            $state = $this->state($input);
            $revision = $order->releasedRevision()->where('status', 'released')->lockForUpdate()->firstOrFail();
            $planned = filled($data['planned_item_id'] ?? null) ? $revision->items()->find($data['planned_item_id']) : null;
            if (filled($data['planned_item_id'] ?? null) && ! $planned) {
                $this->invalid('planned_item_id', 'Selecione um item da revisão liberada desta OS.');
            }
            $service = Service::query()->with('assetTypeLinks')->find($data['service_id']);
            if (! $service || (! $service->active && $planned?->service_id !== $service->id)) {
                $this->invalid('service_id', 'Selecione um serviço disponível.');
            }
            $asset = filled($data['asset_id'] ?? null) ? Asset::query()->where('customer_id', $order->customer_id)->with('assetType')->find($data['asset_id']) : null;
            if (filled($data['asset_id'] ?? null) && ! $asset) {
                $this->invalid('asset_id', 'Selecione um equipamento deste cliente.');
            }
            if ($service->requires_asset && ! $asset && $state['status'] !== ExecutionItemStatus::NotPerformed) {
                $this->invalid('asset_id', 'Identifique o equipamento para registrar este serviço.');
            }
            if ($asset && bccomp($data['quantity'], '1', 3) !== 0) {
                $this->invalid('quantity', 'Registre uma execução por equipamento.');
            }
            if (! $asset && $planned?->asset_type_id && ! preg_match('/^\d+(\.0+)?$/D', $data['quantity'])) {
                $this->invalid('quantity', 'Informe uma quantidade inteira de equipamentos.');
            }
            $repeat = filled($data['repeated_from_item_id'] ?? null) ? $order->executionItems()->find($data['repeated_from_item_id']) : null;
            if (filled($data['repeated_from_item_id'] ?? null) && (! $repeat || ! $repeat->status->final() || $repeat->asset_id !== $asset?->id || $repeat->service_id !== $service->id)) {
                $this->invalid('repeated_from_item_id', 'Selecione uma ocorrência finalizada do mesmo equipamento e serviço.');
            }
            if ($repeat && $planned?->id !== $repeat->planned_item_id) {
                $this->invalid('planned_item_id', 'Mantenha a origem da ocorrência que será repetida.');
            }

            // A generic forecast can be consumed by multiple identified assets.
            if (! $planned && ! $repeat) {
                $candidates = $revision->items()->where('service_id', $service->id)->get()->filter(fn ($line) => $this->matches($line, $service, $asset) && bccomp($this->remaining($order, $line), $data['quantity'], 3) >= 0);
                if ($candidates->count() > 1) {
                    $this->invalid('planned_item_id', 'Há mais de uma previsão correspondente. Selecione sua origem.');
                }
                $planned = $candidates->first();
            }
            if ($asset && ! $repeat && $order->executionItems()->where('asset_id', $asset->id)->where('service_id', $service->id)->exists()) {
                $this->invalid('asset_id', 'Já existe uma ocorrência deste equipamento e serviço na OS. Abra a ocorrência ou registre uma repetição.');
            }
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
            if ($planned && ! $repeat && bccomp($data['quantity'], $this->remaining($order, $planned), 3) > 0) {
                $differences[] = 'quantity_change';
            }
            if (($asset && ! $service->acceptsAssetType($asset->asset_type_id)) || ($service->execution_modes !== ServiceExecutionMode::Both && $service->execution_modes->value !== $data['mode'])
                || ($planned && $planned->planned_mode !== $data['mode'])) {
                $differences[] = 'other';
            }
            if ($repeat) {
                $differences = [...$differences, ...$repeat->discrepancies()->where('kind', '<>', 'not_performed')->pluck('kind')->all()];
            }
            if ($differences && blank($data['difference_reason'] ?? null)) {
                $this->invalid('difference_reason', 'Informe o motivo da diferença em relação ao planejamento ou catálogo.');
            }

            $attendance = null;
            if (filled($data['service_execution_id'] ?? null)) {
                $attendance = $order->executions()->where('reference_work_order_revision_id', $revision->id)->find($data['service_execution_id']);
                if (! $attendance || $attendance->mode->value !== $data['mode']) {
                    $this->invalid('service_execution_id', 'Selecione um atendimento desta OS na modalidade informada.');
                }
                Gate::forUser($actor)->authorize('record', $attendance);
            } else {
                // Reuse the same authorized context creation as DEV-015. Both records commit together.
                $attendance = $this->attendances->create($actor, $order, $key, [
                    'mode' => $data['mode'], 'responsible_membership_id' => $member,
                    'customer_location_id' => $data['customer_location_id'] ?? null, 'location_name' => $data['location_name'] ?? null,
                    'started_at' => $input['started_at'] ?? null,
                ]);
            }

            $item = ServiceExecutionItem::query()->create($state + [
                'customer_id' => $order->customer_id, 'work_order_id' => $order->id, 'service_execution_id' => $attendance->id,
                'reference_work_order_revision_id' => $revision->id, 'planned_item_id' => $planned?->id, 'service_id' => $service->id,
                'asset_id' => $asset?->id, 'responsible_membership_id' => $attendance->responsible_membership_id, 'repeated_from_item_id' => $repeat?->id,
                'quantity' => $data['quantity'], 'requires_document' => $service->requires_document, 'requires_technical_approval' => $service->requires_technical_approval,
                'asset_snapshot' => $asset?->only('id', 'internal_code', 'name', 'tag', 'serial_number', 'manufacturer', 'model', 'asset_type_id', 'asset_type_version_id', 'specifications'),
                'service_snapshot' => $service->only('id', 'code', 'name', 'requires_asset', 'billing_unit'),
                'location_snapshot' => $attendance->location_snapshot, 'created_by_membership_id' => $member, 'registration_key' => $key,
            ]);
            foreach (array_unique($differences) as $kind) {
                $this->flag($actor, $item, $kind, $data['difference_reason']);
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
                $this->invalid('status', 'A execução mudou. Reabra o registro antes de salvar.');
            }
            $state = $this->state($input);
            if (($item->status->final() && $state['status'] !== $item->status)
                || ($item->status === ExecutionItemStatus::InProgress && $state['status'] === ExecutionItemStatus::Pending)) {
                $this->invalid('status', 'Esta transição não é permitida. Registre uma nova ocorrência para refazer o serviço.');
            }
            if (($item->service_snapshot['requires_asset'] ?? false) && ! $item->asset_id && $state['status'] !== ExecutionItemStatus::NotPerformed) {
                $this->invalid('status', 'Este registro de ausência não possui equipamento identificado.');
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
        ])->validate();
        $status = $data['status'] instanceof ExecutionItemStatus ? $data['status'] : ExecutionItemStatus::from($data['status']);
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

    private function matches(WorkOrderRevisionItem $line, Service $service, ?Asset $asset): bool
    {
        return $line->service_id === $service->id && ($line->asset_id ? $line->asset_id === $asset?->id : ($line->asset_type_id ? $line->asset_type_id === $asset?->asset_type_id : ! $asset));
    }

    private function remaining(WorkOrder $order, WorkOrderRevisionItem $line): string
    {
        $used = $order->executionItems()->where('planned_item_id', $line->id)->whereNull('repeated_from_item_id')
            ->where('service_id', $line->service_id)->whereNotIn('status', ['not_performed', 'interrupted'])
            ->when($line->asset_id, fn ($q) => $q->where('asset_id', $line->asset_id))
            ->when(! $line->asset_id && $line->asset_type_id, fn ($q) => $q->where('asset_snapshot->asset_type_id', $line->asset_type_id))
            ->when(! $line->asset_id && ! $line->asset_type_id, fn ($q) => $q->whereNull('asset_id'))
            ->sum('quantity');

        return bcsub($line->quantity, (string) $used, 3);
    }

    private function flag(User $actor, ServiceExecutionItem $item, string $kind, string $reason): void
    {
        $key = hash('sha256', $item->id.':'.$kind);
        $item->discrepancies()->firstOrCreate(['dedupe_key' => $key], [
            'customer_id' => $item->customer_id, 'work_order_id' => $item->work_order_id, 'reference_revision_id' => $item->reference_work_order_revision_id,
            'planned_item_id' => $item->planned_item_id, 'kind' => $kind, 'description' => $reason, 'detected_at' => now('UTC'),
            'detected_by_membership_id' => $this->context->membership()->id, 'actual_quantity' => $item->quantity,
        ]);
    }

    private function finishSave(User $actor, WorkOrder $order, ServiceExecutionItem $item, array $input): void
    {
        if ($item->wasRecentlyCreated) {
            $this->audit->current($actor, 'service_execution_item.recorded', 'service_execution_item', $item->id,
                after: $item->only('work_order_id', 'service_execution_id', 'planned_item_id', 'asset_id', 'service_id', 'status'), customerId: $item->customer_id);
        }
        if (in_array($item->status, [ExecutionItemStatus::NotPerformed, ExecutionItemStatus::Interrupted], true)) {
            $this->flag($actor, $item, 'not_performed', $item->non_execution_reason);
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
        if (! array_key_exists('technical', $input)) {
            return;
        }
        $fields = array_keys(self::TECHNICAL_FIELDS);
        $rules = array_fill_keys(array_map(fn ($field) => 'technical.'.$field, $fields), 'nullable|string|max:20000');
        $data = Validator::make($input, ['technical' => ['array:'.implode(',', $fields)], 'change_reason' => 'nullable|string|max:10000'] + $rules)->validate();
        $content = array_filter(Arr::only($data['technical'] ?? [], $fields), fn ($value) => filled($value));
        ksort($content);
        $hash = hash('sha256', json_encode($content, JSON_THROW_ON_ERROR));
        $previous = $item->currentTechnicalRecord;
        if ((! $previous && $content === []) || $previous?->content_hash === $hash) {
            return;
        }
        if ($previous && blank($data['change_reason'] ?? null)) {
            $this->invalid('change_reason', 'Informe o motivo da nova versão do registro técnico.');
        }
        $record = $item->technicalRecords()->create([
            'customer_id' => $item->customer_id, 'version_no' => ($previous?->version_no ?? 0) + 1,
            'data' => $content, 'content_hash' => $hash, 'created_by_membership_id' => $this->context->membership()->id, 'change_reason' => $data['change_reason'] ?? null,
        ]);
        $item->current_technical_record_id = $record->id;
        $item->save();
        $this->audit->current($actor, 'technical_record.saved', 'technical_record', $record->id, after: ['execution_item_id' => $item->id, 'version_no' => $record->version_no, 'content_hash' => $hash], customerId: $item->customer_id);
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
