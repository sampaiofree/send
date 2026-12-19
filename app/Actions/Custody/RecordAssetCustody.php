<?php

namespace App\Actions\Custody;

use App\Enums\AssetCustodyEventType;
use App\Models\Asset;
use App\Models\AssetCustodyEvent;
use App\Models\StoredFile;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Files\PrivateFiles;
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

    public function execute(User $actor, WorkOrder $record, string $key, AssetCustodyEventType $type, array $input, ?UploadedFile $evidence = null): Collection
    {
        Gate::forUser($actor)->authorize('recordCustody', $record);
        $data = Validator::make(array_merge($input, ['registration_key' => $key]), [
            'tenant_id' => 'missing', 'customer_id' => 'missing', 'execution_item_id' => 'missing', 'evidence_file_id' => 'missing',
            'registration_key' => 'required|uuid', 'asset_ids' => 'required|array|min:1|max:100', 'asset_ids.*' => 'required|integer|min:1|distinct',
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
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('recordCustody', $order);
            if ($existing = $this->existing($actor, $order, $key, $type, $data['asset_ids'])) {
                if ($file) {
                    // Roll back the extra uploaded object's metadata on a concurrent retry.
                    $this->invalid('asset_ids', 'O evento já foi registrado. Atualize a listagem.');
                }

                return $existing;
            }

            $assets = Asset::query()->where('customer_id', $order->customer_id)->whereKey($data['asset_ids'])->lockForUpdate()->get();
            if ($assets->count() !== count($data['asset_ids'])) {
                $this->invalid('asset_ids', 'Selecione somente equipamentos pertencentes ao cliente desta OS.');
            }
            $member = $this->context->membership()->id;
            $actual = $occurred->utc();
            $events = collect();
            foreach ($assets as $asset) {
                $last = $order->custodyEvents()->where('asset_id', $asset->id)->latest('id')->first();
                if ($last ? ! $last->event_type->permits($type) : $type !== AssetCustodyEventType::Received) {
                    $this->invalid('asset_ids', 'A situação de '.$asset->internal_code.' não permite este evento. Atualize a listagem.');
                }
                if ($last && $actual->lessThan($last->occurred_at)) {
                    $this->invalid('occurred_at', 'Informe um horário igual ou posterior ao último evento de '.$asset->internal_code.'.');
                }
                // Match a single known service occurrence; multiple services can share the same physical custody.
                $items = $order->executionItems()->where('asset_id', $asset->id)->limit(2)->pluck('id');
                $event = $order->custodyEvents()->create([
                    'customer_id' => $order->customer_id, 'asset_id' => $asset->id,
                    'execution_item_id' => $items->count() === 1 ? $items->first() : null,
                    'event_type' => $type, 'occurred_at' => $actual, 'recorded_by_membership_id' => $member,
                    'external_person_name' => filled($data['external_person_name'] ?? null) ? trim($data['external_person_name']) : null,
                    'condition_notes' => $data['condition_notes'] ?? null, 'evidence_file_id' => $file?->id,
                    'asset_snapshot' => $asset->only('id', 'internal_code', 'name', 'tag', 'serial_number', 'manufacturer', 'model'),
                    'registration_key' => $key,
                ]);
                $this->audit->current($actor, 'asset_custody_event.recorded', 'asset_custody_event', $event->id, after: [
                    'work_order_id' => $order->id, 'asset_id' => $asset->id, 'event_type' => $type->value, 'occurred_at' => $actual->toIso8601String(),
                ], customerId: $order->customer_id);
                $events->push($event);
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

    private function existing(User $actor, WorkOrder $order, string $key, AssetCustodyEventType $type, array $assets): ?Collection
    {
        Gate::forUser($actor)->authorize('recordCustody', $order);
        $events = AssetCustodyEvent::query()->where('registration_key', $key)->get();
        if ($events->isEmpty()) {
            return null;
        }
        $valid = $events->every(fn ($event) => $event->work_order_id === $order->id
            && $event->recorded_by_membership_id === $this->context->membership()->id && $event->event_type === $type);
        abort_unless($valid && $events->pluck('asset_id')->sort()->values()->all() === collect($assets)->sort()->values()->all(), 403);

        return $events;
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
