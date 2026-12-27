<?php

namespace App\Services\CustomerRequests;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\AssetTypeVersion;
use App\Models\CustomerRequest;
use App\Services\AssetTypes\SpecificationValidator;
use Illuminate\Validation\ValidationException;

final readonly class RequestEquipment
{
    public function __construct(private SpecificationValidator $validator) {}

    /** Resolve all rows under the request transaction, keeping saved versions for unchanged selections. */
    public function resolve(int $customerId, array $rows, ?CustomerRequest $request): array
    {
        $existing = $request?->items->keyBy('id') ?? collect();
        $items = collect($rows);
        $assets = Asset::query()->where('customer_id', $customerId)->where('status', AssetStatus::Active)
            ->whereKey($items->pluck('asset_id')->filter()->all())->lockForUpdate()
            ->get(['id', 'asset_type_id', 'internal_code', 'name', 'serial_number', 'tag'])->keyBy('id');
        $types = AssetType::query()->where('active', true)
            ->whereKey($items->pluck('asset_type_id')->concat($assets->pluck('asset_type_id'))->filter()->all())
            ->lockForUpdate()->get()->keyBy('id');
        $versions = AssetTypeVersion::query()->whereKey($types->pluck('current_version_id')
            ->concat($existing->pluck('asset_type_version_id'))->filter()->unique()->all())->get()->keyBy('id');

        foreach ($rows as $index => &$row) {
            $asset = $assets->get($row['asset_id']);
            $type = $types->get($asset?->asset_type_id ?? $row['asset_type_id']);
            $field = $row['asset_id'] ? 'asset_id' : 'asset_type_id';
            $path = "items.$index.$field";
            if (($row['asset_id'] && ! $asset) || ($row[$field] && ! $type)) {
                throw ValidationException::withMessages([$path => 'Selecione um registro ativo e disponível para este cliente.']);
            }
            $saved = $existing->get($row['id'] ?? null);
            if (isset($row['id']) && ! $saved) {
                throw ValidationException::withMessages([$path => 'O item não pertence a este rascunho. Reabra a solicitação.']);
            }
            $unchanged = $saved && $saved->asset_id === $asset?->id && (int) $saved->asset_type_id === (int) $row['asset_type_id'];
            $versionId = $unchanged ? $saved->asset_type_version_id : $type?->current_version_id;
            $version = $versions->get($versionId);
            $fields = $version?->requestFields() ?? [];
            // A selection alone can use the current version. Submitted technical values require the exact version.
            $hasTechnicalValues = array_any($version?->schema['fields'] ?? [],
                fn ($field) => array_key_exists($field['key'], $row['equipment_data'] ?? []));
            if (($versionId && ! $version)
                || (($row['asset_type_version_id'] || $hasTechnicalValues) && (int) $row['asset_type_version_id'] !== (int) $versionId)) {
                throw ValidationException::withMessages([$path => 'Os campos do equipamento mudaram. Os valores foram mantidos. Confira a seleção e a versão antes de salvar.']);
            }
            $row['asset_type_version_id'] = $versionId;
            $row['equipment_label'] = $unchanged ? $saved->equipment_label : ($asset
                ? implode(' · ', array_filter([$type->name, $asset->internal_code, $asset->name, $asset->tag, $asset->serial_number], filled(...)))
                : $type?->name);
            $row['equipment_data'] = $this->normalize($fields, $row['equipment_data'] ?? [], $index);
        }

        return $rows;
    }

    private function normalize(array $fields, array $values, int $index): ?array
    {
        try {
            return $this->validator->partialInput(['fields' => $fields], $values) ?: null;
        } catch (ValidationException $error) {
            $key = str(array_key_first($error->errors()))->after('specifications.')->toString();
            throw ValidationException::withMessages(["items.$index.equipment_data.$key" => $error->getMessage()]);
        }
    }

    /** Suggest compatible values when a customer asset is selected. */
    public function suggestions(AssetTypeVersion $version, Asset $asset): array
    {
        $old = array_column($asset->schemaVersion->schema['fields'], null, 'key');
        $specifications = $asset->specifications;
        $values = $confirm = [];
        foreach ($version->requestFields() as $field) {
            $key = $field['key'];
            $basic = isset(AssetTypeVersion::REQUEST_ATTRIBUTES[$key]);
            $value = $basic ? $asset->$key : ($specifications[$key] ?? null);
            if (blank($value)) {
                continue;
            }
            if (! $basic
                && (($old[$key]['type'] ?? null) !== $field['type'] || ($old[$key]['unit'] ?? null) !== ($field['unit'] ?? null))) {
                $confirm[] = $field['label'];

                continue;
            }
            try {
                $values += $this->validator->values(['fields' => [$field]], [$key => $value], requireComplete: false);
            } catch (ValidationException) {
                $confirm[] = $field['label'];
            }
        }

        return [$values, $confirm];
    }
}
