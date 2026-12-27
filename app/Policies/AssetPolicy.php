<?php

namespace App\Policies;

use App\Actions\Certificates\ArchiveRegistration;
use App\Actions\Registrations\RegistrationContext;
use App\Actions\ServiceCases\CaseEquipmentRegistration;
use App\Enums\PermissionKey;
use App\Models\Asset;
use App\Models\Certificate;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;

class AssetPolicy
{
    public function __construct(private PermissionResolver $permissions) {}

    public function viewAny(User $actor): bool
    {
        return $this->permissions->allows($actor, PermissionKey::AssetsManage);
    }

    public function viewMovement(User $actor): bool
    {
        return $this->viewAny($actor) && $this->permissions->allows($actor, PermissionKey::AssetsViewMovement);
    }

    public function view(User $actor, Asset $asset): bool
    {
        $membership = $this->permissions->activeMembership($actor);

        return $membership !== null && $asset->tenant_id === $membership->tenant_id && $this->viewAny($actor);
    }

    public function create(User $actor, ?RegistrationContext $context = null): bool
    {
        if (! $context || ! $this->viewAny($actor)) {
            return false;
        }

        return $context instanceof ArchiveRegistration
            ? $actor->can('importExisting', Certificate::class)
            : CaseEquipmentRegistration::resolve($actor, $context) !== null;
    }

    public function update(User $actor, Asset $asset): bool
    {
        return $this->view($actor, $asset);
    }

    public function delete(User $actor, Asset $asset): bool
    {
        return false;
    }
}
