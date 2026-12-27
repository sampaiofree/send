<?php

namespace App\Actions\Custody;

use App\Actions\ServiceCases\ItemEquipment;
use App\Enums\AssetCustodyEventType;
use App\Models\Asset;
use App\Models\AssetCustodyEvent;
use App\Models\CustodyHistory;
use App\Models\CustomerRequest;
use App\Models\StoredFile;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Files\PrivateFiles;
use App\Services\ServiceCases\EquipmentMode;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class RecordAssetCustody
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private TenantContext $context,
        private ActivityRecorder $audit,
        private PrivateFiles $files,
    ) {}

    public function execute(User $actor, WorkOrder|CustomerRequest $record, string $key, AssetCustodyEventType $type, array $input, ?UploadedFile $evidence = null): Collection
    {
        Gate::forUser($actor)->authorize('recordCustody', $record);
        $data = Validator::make(array_merge($input, ['registration_key' => $key]), [
            'work_order_id' => 'missing', 'customer_request_id' => 'missing', 'tenant_id' => 'missing', 'customer_id' => 'missing', 'execution_item_id' => 'missing', 'evidence_file_id' => 'missing',
            'registration_key' => 'required|uuid', 'asset_ids' => 'required|array|min:1|max:100', 'asset_ids.*' => 'required|integer|min:1|distinct',
            'links' => $type === AssetCustodyEventType::Received ? 'sometimes|array|max:100' : 'missing',
            'links.*' => 'nullable|array|max:100',
            'links.*.*' => 'integer|min:1',
            'occurred_at' => 'required|date_format:Y-m-d H:i:s',
            'external_person_name' => 'nullable|string|max:255',
            'condition_notes' => [$type === AssetCustodyEventType::ConditionChecked ? 'required' : 'nullable', 'string', 'max:10000'],
        ])->validate();
        $data['asset_ids'] = array_map('intval', $data['asset_ids']);
        $occurred = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $data['occurred_at'], $this->context->tenant()->timezone);
        if (! $occurred || $occurred->format('Y-m-d H:i:s') !== $data['occurred_at'] || $occurred->isFuture() || $occurred->utc()->year < 1000) {
            $this->invalid('occurred_at', 'Informe a data e hora reais do evento, sem horário futuro.');
        }

        if ($existing = $this->existing($actor, $record, $key, $type, $data['asset_ids'])) {
            return $existing;
        }

        $save = fn (?StoredFile $file = null) => $this->transaction->run(function () use ($actor, $record, $key, $type, $data, $occurred, $file) {
            $context = $record::query()->lockForUpdate()->findOrFail($record->id);
            if ($existing = $this->existing($actor, $context, $key, $type, $data['asset_ids'])) {
                if ($file) {
                    // Roll back the extra uploaded object's metadata on a concurrent retry.
                    $this->invalid('asset_ids', 'O evento já foi registrado. Atualize a listagem.');
                }

                return $existing;
            }

            $gate = Gate::forUser($actor);
            if ($type === AssetCustodyEventType::Received && $gate->denies('receive', $context)) {
                $this->invalid('asset_ids', 'Este atendimento não aceita novas entradas. Confira a solicitação ou a OS vinculada.');
            }
            if ($context instanceof CustomerRequest && $context->proposals()->whereHas('workOrder', fn ($q) => $q->where('origin', 'proposal'))->exists()) {
                $this->invalid('asset_ids', 'A proposta foi aceita. Continue pela OS vinculada.');
            }

            $assets = Asset::query()->where('customer_id', $context->customer_id)->whereKey($data['asset_ids'])->orderBy('id')->lockForUpdate()->get();
            if ($assets->count() !== count($data['asset_ids'])) {
                $this->invalid('asset_ids', 'Selecione somente equipamentos pertencentes ao cliente do atendimento.');
            }
            $member = $this->context->membership()->id;
            $actual = $occurred->utc();
            $events = collect();
            // The asset locks serialize competing receipts even on unrelated requests/orders.
            $latest = CustodyHistory::query()->latestPerAssetAndOrder($data['asset_ids'])->get()->groupBy('asset_id');
            $modes = $type === AssetCustodyEventType::Received
                ? EquipmentMode::forDocument(ItemEquipment::receiptDocument($context)) : [];
            $orderId = $context instanceof WorkOrder ? $context->id : null;
            $requestId = $context instanceof CustomerRequest ? $context->id : null;
            $items = $orderId ? $context->executionItems()->whereIn('asset_id', $data['asset_ids'])->get(['id', 'asset_id'])->groupBy('asset_id') : collect();
            foreach ($assets as $asset) {
                $history = $latest->get($asset->id, collect());
                $last = $history->first(fn ($event) => $orderId ? $event->related_order_id === $orderId : $event->related_request_id === $requestId);
                if ($type === AssetCustodyEventType::Received) {
                    if (($modes[$asset->id] ?? null) === 'field') {
                        $this->invalid('asset_ids', 'O equipamento '.$asset->internal_code.' está vinculado a serviço externo neste atendimento e não pode ser recebido.');
                    }
                    if ($history->contains(fn ($event) => $event->event_type !== AssetCustodyEventType::Returned)) {
                        $this->invalid('asset_ids', 'Já há uma entrada em aberto para '.$asset->internal_code.'. Registre a devolução antes de receber novamente.');
                    }
                    $last = $history->sortByDesc('occurred_at')->first();
                }
                if ($last ? ! $last->event_type->permits($type) : $type !== AssetCustodyEventType::Received) {
                    $this->invalid('asset_ids', 'A situação de '.$asset->internal_code.' não permite este evento. Atualize a listagem.');
                }
                if ($last && $actual->lessThan($last->occurred_at)) {
                    $this->invalid('occurred_at', 'Informe um horário igual ou posterior ao último evento de '.$asset->internal_code.'.');
                }
                // Match a single known service occurrence; multiple services can share the same physical custody.
                $matches = $items->get($asset->id, collect());
                $event = AssetCustodyEvent::query()->create([
                    'work_order_id' => $orderId, 'customer_request_id' => $requestId,
                    'customer_id' => $context->customer_id, 'asset_id' => $asset->id,
                    'execution_item_id' => $matches->count() === 1 ? $matches->first()->id : null,
                    'event_type' => $type, 'occurred_at' => $actual, 'recorded_by_membership_id' => $member,
                    'external_person_name' => filled($data['external_person_name'] ?? null) ? trim($data['external_person_name']) : null,
                    'condition_notes' => $data['condition_notes'] ?? null, 'evidence_file_id' => $file?->id,
                    'asset_snapshot' => $asset->only('id', 'internal_code', 'name', 'tag', 'serial_number', 'manufacturer', 'model'),
                    'registration_key' => $key,
                ]);
                $this->audit->current($actor, 'asset_custody_event.recorded', 'asset_custody_event', $event->id, after: [
                    'work_order_id' => $orderId, 'customer_request_id' => $requestId, 'asset_id' => $asset->id, 'event_type' => $type->value, 'occurred_at' => $actual->toIso8601String(),
                ], customerId: $context->customer_id);
                $events->push($event);
            }

            if ($requested = array_filter($data['links'] ?? [])) {
                $lines = ItemEquipment::receiptLines($context);
                foreach ($requested as $key => $ids) {
                    $line = $lines->get($key);
                    if (! $line || array_diff($ids, $data['asset_ids'])) {
                        $this->invalid('asset_ids', 'Confira os equipamentos e os serviços deste recebimento.');
                    }
                    $line = $line->newQuery()->lockForUpdate()->findOrFail($line->id);
                    $existing = $line->equipmentLinks()->lockForUpdate()->pluck('asset_id');
                    $new = array_values(array_diff($ids, $existing->all()));
                    if (count($new) + $existing->count() > ItemEquipment::capacity($line)) {
                        $events->first()->linkCapacityExceeded = true;

                        continue;
                    }
                    ItemEquipment::add($line, $new, 'receipt', "links.$key");
                }
            }

            return $events;
        });

        try {
            return $evidence ? $this->files->recordCustodyEvidence($actor, $record, $evidence, $save) : $save();
        } catch (ValidationException $failure) {
            if ($existing = $this->existing($actor, $record, $key, $type, $data['asset_ids'])) {
                return $existing;
            }
            throw $failure;
        }
    }

    private function existing(User $actor, WorkOrder|CustomerRequest $context, string $key, AssetCustodyEventType $type, array $assets): ?Collection
    {
        Gate::forUser($actor)->authorize('recordCustody', $context);
        $events = AssetCustodyEvent::query()->where('registration_key', $key)->get();
        if ($events->isEmpty()) {
            return null;
        }
        $valid = $events->every(fn ($event) => ($context instanceof WorkOrder ? $event->work_order_id : $event->customer_request_id) === $context->id
            && $event->recorded_by_membership_id === $this->context->membership()->id && $event->event_type === $type);
        abort_unless($valid && $events->pluck('asset_id')->sort()->values()->all() === collect($assets)->sort()->values()->all(), 403);

        return $events;
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
