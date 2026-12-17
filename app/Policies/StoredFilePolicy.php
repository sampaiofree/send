<?php

namespace App\Policies;

use App\Enums\FilePurpose;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;

class StoredFilePolicy
{
    public function __construct(private PermissionResolver $permissions) {}

    public function upload(User $actor, FilePurpose $purpose): bool
    {
        return $purpose !== FilePurpose::DemoPdf && $this->permissions->allows($actor, $purpose->permission());
    }

    public function generateDemoPdf(User $actor): bool
    {
        return app()->environment(['local', 'testing'])
            && $this->permissions->allows($actor, FilePurpose::DemoPdf->permission());
    }

    public function download(User $actor, StoredFile $file): bool
    {
        $membership = $this->permissions->activeMembership($actor);

        return $membership !== null && $file->tenant_id === $membership->tenant_id
            && $file->customer_id === null && $file->status === 'ready'
            && ($file->purpose === FilePurpose::DemoPdf
                ? $this->generateDemoPdf($actor)
                : $this->upload($actor, $file->purpose));
    }
}
