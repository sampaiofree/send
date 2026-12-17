<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Platform\PlatformAccess;

class TenantPolicy
{
    public function __construct(private PlatformAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $this->access->allows($actor);
    }

    public function view(User $actor, Tenant $tenant): bool
    {
        return $this->access->allows($actor);
    }

    public function create(User $actor): bool
    {
        return $this->access->allows($actor);
    }

    public function update(User $actor, Tenant $tenant): bool
    {
        return $this->access->allows($actor);
    }

    public function changeStatus(User $actor, Tenant $tenant): bool
    {
        return $this->access->allows($actor);
    }

    public function inviteAdministrator(User $actor, Tenant $tenant): bool
    {
        return $this->access->allows($actor);
    }
}
