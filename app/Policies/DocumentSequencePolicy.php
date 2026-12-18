<?php

namespace App\Policies;

use App\Enums\PermissionKey;
use App\Models\DocumentSequence;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;

class DocumentSequencePolicy
{
    public function __construct(private PermissionResolver $permissions) {}

    public function viewAny(User $actor): bool
    {
        return $this->permissions->allows($actor, PermissionKey::NumberingManage);
    }

    public function view(User $actor, DocumentSequence $sequence): bool
    {
        $membership = $this->permissions->activeMembership($actor);

        return $membership !== null && $sequence->tenant_id === $membership->tenant_id && $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function update(User $actor, DocumentSequence $sequence): bool
    {
        return $this->view($actor, $sequence);
    }

    public function delete(User $actor, DocumentSequence $sequence): bool
    {
        return false;
    }
}
