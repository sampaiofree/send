<?php

namespace App\Policies;

use App\Enums\FilePurpose;
use App\Models\AssetCustodyEvent;
use App\Models\CertificateRevisionFile;
use App\Models\ExecutionAttachment;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;

class StoredFilePolicy
{
    public function __construct(private PermissionResolver $permissions) {}

    public function upload(User $actor, FilePurpose $purpose): bool
    {
        return ! in_array($purpose, [FilePurpose::DemoPdf, FilePurpose::ExecutionAttachment, FilePurpose::CustodyEvidence, FilePurpose::CertificateCandidate, FilePurpose::CertificateFinal], true) && $this->permissions->allows($actor, $purpose->permission());
    }

    public function generateDemoPdf(User $actor): bool
    {
        return app()->environment(['local', 'testing'])
            && $this->permissions->allows($actor, FilePurpose::DemoPdf->permission());
    }

    public function download(User $actor, StoredFile $file): bool
    {
        $membership = $this->permissions->activeMembership($actor);

        if ($membership && $file->tenant_id === $membership->tenant_id && $file->status === 'ready' && $file->purpose === FilePurpose::ExecutionAttachment) {
            $attachment = ExecutionAttachment::query()->where('customer_id', $file->customer_id)->where('stored_file_id', $file->id)->first();

            return $attachment && $actor->can('view', $attachment->item);
        }

        if ($membership && $file->tenant_id === $membership->tenant_id && $file->status === 'ready' && $file->purpose === FilePurpose::CustodyEvidence) {
            $event = AssetCustodyEvent::query()->where('customer_id', $file->customer_id)->where('evidence_file_id', $file->id)->first();

            return $event && $actor->can('view', $event);
        }

        if ($membership && $file->tenant_id === $membership->tenant_id && $file->status === 'ready' && in_array($file->purpose, [FilePurpose::CertificateCandidate, FilePurpose::CertificateFinal], true)) {
            $link = CertificateRevisionFile::query()->where('customer_id', $file->customer_id)->where('stored_file_id', $file->id)->with('revision.certificate')->first();

            return $link && $actor->can('view', $link->revision->certificate)
                && ($file->purpose === FilePurpose::CertificateCandidate
                    || ($link->revision->status === 'published' && $link->revision->final_pdf_file_id === $file->id));
        }

        return $membership !== null && $file->tenant_id === $membership->tenant_id
            && $file->customer_id === null && $file->status === 'ready'
            && ($file->purpose === FilePurpose::DemoPdf
                ? $this->generateDemoPdf($actor)
                : $this->upload($actor, $file->purpose));
    }
}
