<?php

namespace App\Policies;

use App\Enums\PermissionKey;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;

class ServicePolicy
{
    public function __construct(private PermissionResolver $permissions) {}

    public function viewAny(User $actor): bool
    {
        return $this->permissions->allows($actor, PermissionKey::ServicesManage);
    }

    public function view(User $actor, Service|ServiceCategory $record): bool
    {
        $membership = $this->permissions->activeMembership($actor);

        return $membership !== null && $record->tenant_id === $membership->tenant_id && $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function update(User $actor, Service|ServiceCategory $record): bool
    {
        return $this->view($actor, $record);
    }

    public function delete(User $actor, Service|ServiceCategory $record): bool
    {
        return false;
    }
}
