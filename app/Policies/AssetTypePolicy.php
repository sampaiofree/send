<?php

namespace App\Policies;

use App\Enums\PermissionKey;
use App\Models\AssetType;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;

class AssetTypePolicy
{
    public function __construct(private PermissionResolver $permissions) {}

    public function viewAny(User $actor): bool
    {
        return $this->permissions->allows($actor, PermissionKey::AssetTypesManage);
    }

    public function view(User $actor, AssetType $assetType): bool
    {
        $membership = $this->permissions->activeMembership($actor);

        return $membership !== null && $assetType->tenant_id === $membership->tenant_id && $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function update(User $actor, AssetType $assetType): bool
    {
        return $this->view($actor, $assetType);
    }

    public function delete(User $actor, AssetType $assetType): bool
    {
        return false;
    }
}
