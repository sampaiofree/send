<?php

namespace App\Policies;

use App\Enums\PermissionKey;
use App\Models\Asset;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;

class AssetPolicy
{
    public function __construct(private PermissionResolver $permissions) {}

    public function viewAny(User $actor): bool
    {
        return $this->permissions->allows($actor, PermissionKey::AssetsManage);
    }

    public function view(User $actor, Asset $asset): bool
    {
        $membership = $this->permissions->activeMembership($actor);

        return $membership !== null && $asset->tenant_id === $membership->tenant_id && $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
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
