<?php

namespace App\Actions\Locations;

use App\Enums\CustomerLocationType as Classification;
use App\Enums\PermissionKey;
use App\Models\CustomerLocationType;
use App\Models\SectorCatalog;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class ManageLocationCatalog
{
    public function __construct(private AuthorizationTransaction $transaction, private ActivityRecorder $audit) {}

    public function saveType(User $actor, ?CustomerLocationType $record, array $data): CustomerLocationType
    {
        return $this->transaction->run(function () use ($actor, $record, $data) {
            Gate::forUser($actor)->authorize(PermissionKey::LocationCatalogManage->value);
            $type = $record ? CustomerLocationType::query()->findOrFail($record->id) : new CustomerLocationType;
            $name = $this->name($data);
            if (CustomerLocationType::query()->where('name', $name)->when($type->exists, fn ($q) => $q->whereKeyNot($type->id))->exists()) {
                $this->duplicate();
            }
            $before = $type->exists ? $type->only('name', 'active') : [];
            if (! $type->exists) {
                $type->code = 'custom-'.Str::uuid();
                $type->type = Classification::Other;
            }
            $type->fill(['name' => $name, 'active' => $data['active'] ?? $type->active ?? true])->save();
            $this->audit->current($actor, 'location_type.saved', 'customer_location_type', $type->id, $before, $type->only('name', 'active'));

            return $type;
        });
    }

    public function saveSector(User $actor, int $typeId, ?SectorCatalog $record, array $data): SectorCatalog
    {
        return $this->transaction->run(function () use ($actor, $typeId, $record, $data) {
            $gate = Gate::forUser($actor);
            if ($record || ! $gate->allows(PermissionKey::SectorCreate->value)) {
                $gate->authorize(PermissionKey::LocationCatalogManage->value);
            }
            $type = CustomerLocationType::query()->findOrFail($typeId);
            $sector = $record ? $type->sectors()->findOrFail($record->id) : $type->sectors()->make();
            if (! $sector->exists && ! $type->active) {
                throw ValidationException::withMessages(['name' => 'O tipo da instalação está inativo.']);
            }
            $name = $this->name($data);
            if ($type->sectors()->where('name', $name)->when($sector->exists, fn ($q) => $q->whereKeyNot($sector->id))->exists()) {
                $this->duplicate();
            }
            $before = $sector->exists ? $sector->only('name', 'active') : [];
            $sector->fill(['name' => $name, 'active' => $record ? ($data['active'] ?? $sector->active) : true])->save();
            $this->audit->current($actor, 'sector_catalog.saved', 'sector_catalog', $sector->id, $before, $sector->only('name', 'active'));

            return $sector;
        });
    }

    private function name(array $data): string
    {
        $validated = Validator::make($data, ['name' => 'required|string|max:160', 'active' => 'sometimes|boolean'])->validate();
        $name = Str::squish($validated['name']);
        Validator::make(['name' => $name], ['name' => 'required|string|max:160'])->validate();

        return $name;
    }

    private function duplicate(): never
    {
        throw ValidationException::withMessages(['name' => 'Já existe um cadastro com este nome.']);
    }
}
