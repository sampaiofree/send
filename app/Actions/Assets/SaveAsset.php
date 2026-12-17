<?php

namespace App\Actions\Assets;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\CustomerLocation;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AssetTypes\SpecificationValidator;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class SaveAsset
{
    public function __construct(private AuthorizationTransaction $transaction, private SpecificationValidator $validator, private ActivityRecorder $audit) {}

    public function execute(User $actor, ?Asset $record, array $data): Asset
    {
        return $this->transaction->run(function () use ($actor, $record, $data) {
            $creating = $record === null;
            $asset = $creating ? new Asset : Asset::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize($creating ? 'create' : 'update', $creating ? Asset::class : $asset);

            $validated = Validator::make($data, [
                'customer_id' => ['required', 'integer', 'min:1'],
                'customer_location_id' => ['nullable', 'integer', 'min:1'],
                'asset_type_id' => ['required', 'integer', 'min:1'],
                'asset_type_version_id' => ['required', 'integer', 'min:1'],
                'name' => ['nullable', 'string', 'max:255'],
                'tag' => ['nullable', 'string', 'max:120'],
                'serial_number' => ['nullable', 'string', 'max:120'],
                'manufacturer' => ['nullable', 'string', 'max:160'],
                'model' => ['nullable', 'string', 'max:160'],
                'location_detail' => ['nullable', 'string', 'max:255'],
                'specifications' => ['sometimes', 'array'],
                'status' => [$creating ? 'required' : 'sometimes', Rule::enum(AssetStatus::class)],
                'notes' => ['nullable', 'string', 'max:10000'],
                'confirm_duplicates' => ['sometimes', 'boolean'],
                'confirm_type_change' => ['sometimes', 'boolean'],
            ])->validate();

            $customer = Customer::query()->find($validated['customer_id']);
            if (! $customer || (! $customer->active && $asset->customer_id !== $customer->id)) {
                $this->fail('customer_id', 'Selecione um cliente ativo e disponível.');
            }
            $locationId = $validated['customer_location_id'] ?? null;
            if ($locationId !== null) {
                $location = CustomerLocation::query()->where('customer_id', $customer->id)->find($locationId);
                if (! $location || (! $location->active && $asset->customer_location_id !== $location->id)) {
                    $this->fail('customer_location_id', 'Selecione uma localização ativa deste cliente.');
                }
            }

            $type = AssetType::query()->lockForUpdate()->find($validated['asset_type_id']);
            if (! $type || (! $type->active && $asset->asset_type_id !== $type->id)) {
                $this->fail('asset_type_id', 'Selecione um tipo de equipamento ativo e disponível.');
            }
            $sameType = $asset->exists && $asset->asset_type_id === $type->id;
            $versionId = $sameType ? $asset->asset_type_version_id : $type->current_version_id;
            if ((int) $validated['asset_type_version_id'] !== $versionId) {
                $this->fail('asset_type_id', 'A versão dos campos técnicos mudou. Os valores preenchidos foram mantidos. Use Atualizar campos e revise a nova versão antes de salvar.');
            }
            $version = $type->versions()->findOrFail($versionId);
            if (! $creating && ! $sameType && ! ($validated['confirm_type_change'] ?? false)) {
                $this->fail('confirm_type_change', 'Confirme a alteração do tipo e das especificações.');
            }

            foreach (['name', 'tag', 'serial_number', 'manufacturer', 'model', 'location_detail', 'notes'] as $field) {
                $validated[$field] = filled($validated[$field] ?? null) ? trim($validated[$field]) : null;
            }
            $validated['customer_location_id'] = $locationId;
            $validated['specifications'] = $this->validator->values($version->schema, $validated['specifications'] ?? []);
            $duplicates = Asset::query()->possibleDuplicates($customer->id, $validated['tag'], $validated['serial_number'], $asset->id)->exists();
            if ($duplicates && ! ($validated['confirm_duplicates'] ?? false)) {
                $this->fail('confirm_duplicates', 'Confira os equipamentos com TAG ou número de série coincidentes e confirme para salvar.');
            }

            $before = $creating ? [] : $asset->only([...$asset->getFillable(), 'internal_code']);
            if (! $creating) {
                ksort($before['specifications']);
            }
            $asset->fill(Arr::except($validated, ['confirm_duplicates', 'confirm_type_change']));
            if ($creating) {
                $tenant = Tenant::query()->findOrFail(app(TenantContext::class)->tenantId());
                $asset->internal_code = sprintf('EQP-%06d', $tenant->next_asset_number);
                $tenant->next_asset_number++;
                $tenant->save();
            }
            $asset->save();
            $after = $asset->only([...$asset->getFillable(), 'internal_code']);
            ksort($after['specifications']);
            if ($before !== $after) {
                $this->audit->current($actor, $creating ? 'asset.created' : 'asset.updated', 'asset', $asset->id, $before, $after, ['duplicates_confirmed' => $duplicates], $customer->id);
            }

            return $asset;
        });
    }

    public function changeStatus(User $actor, Asset $record, AssetStatus $status): Asset
    {
        return $this->transaction->run(function () use ($actor, $record, $status) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('update', $asset);
            $before = $asset->status;
            if ($before !== $status) {
                $asset->status = $status;
                $asset->save();
                $this->audit->current($actor, 'asset.status_changed', 'asset', $asset->id, ['status' => $before->value], ['status' => $status->value], customerId: $asset->customer_id);
            }

            return $asset;
        });
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
