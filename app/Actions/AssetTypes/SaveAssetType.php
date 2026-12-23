<?php

namespace App\Actions\AssetTypes;

use App\Models\AssetType;
use App\Models\User;
use App\Services\AssetTypes\SpecificationValidator;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Authorization\PermissionResolver;
use App\Services\Catalog\DuplicateCheck;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class SaveAssetType
{
    public function __construct(private AuthorizationTransaction $transaction, private SpecificationValidator $validator, private ActivityRecorder $audit) {}

    public function execute(User $actor, ?AssetType $record, array $data, ?int $expectedVersion = null): AssetType
    {
        return $this->transaction->run(function () use ($actor, $record, $data, $expectedVersion) {
            $creating = $record === null;
            $type = $creating ? new AssetType : AssetType::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize($creating ? 'create' : 'update', $creating ? AssetType::class : $type);
            $current = $type->currentVersion;
            if (! $creating && $type->current_version_id !== $expectedVersion) {
                throw ValidationException::withMessages(['fields' => 'A configuração foi alterada. Reabra a página antes de salvar.']);
            }

            $validated = Validator::make($data, [
                'name' => ['required', 'string', 'max:160', 'not_regex:/[<>]/'],
                'description' => ['nullable', 'string', 'max:10000', 'not_regex:/[<>]/'],
                'active' => ['required', 'boolean'],
                'fields' => ['present', 'array'],
                'request_attributes' => ['sometimes', 'array', 'list'],
                'request_attributes.*' => ['string', 'distinct', 'in:manufacturer,model'],
                'change_reason' => ['nullable', 'string', 'max:10000', 'not_regex:/[<>]/'],
            ])->validate();
            $currentFields = $current?->schema['fields'] ?? [];
            $attributes = $current?->schema['request_attributes'] ?? [];
            $schema = $this->validator->schema($validated['fields'], $currentFields, $validated['request_attributes'] ?? $attributes);
            $before = $creating ? [] : $type->only(['name', 'description', 'active', 'current_version_id']);
            $review = DuplicateCheck::verify($type, $validated + ['confirm_duplicates' => $data['confirm_duplicates'] ?? false]);
            $type->fill(collect($validated)->only(['name', 'description', 'active'])->all());
            if ($creating) {
                $type->code = 'TYPE-'.Str::uuid();
            }
            $type->save();
            if ($current === null || $schema !== $this->validator->schema($currentFields, $currentFields, $attributes)) {
                $version = $type->versions()->create([
                    'version_no' => ($current?->version_no ?? 0) + 1,
                    'schema' => $schema,
                    'created_by_membership_id' => app(PermissionResolver::class)->activeMembership($actor)->id,
                    'change_reason' => $validated['change_reason'] ?? null,
                ]);
                $type->currentVersion()->associate($version);
                $type->save();
            }
            $after = $type->only(['name', 'description', 'active', 'current_version_id']);
            if ($before !== $after) {
                $this->audit->current($actor, $creating ? 'asset_type.created' : 'asset_type.updated', 'asset_type', $type->id, $before, $after, $review);
            }

            return $type;
        });
    }
}
