<?php

namespace App\Policies;

use App\Enums\FilePurpose;
use App\Models\CertificateRevisionFile;
use App\Models\CustodyHistory;
use App\Models\CustodyReceipt;
use App\Models\CustomerRequest;
use App\Models\DiscrepancyEvent;
use App\Models\ExecutionAttachment;
use App\Models\ProposalDecision;
use App\Models\ProposalRevision;
use App\Models\StoredFile;
use App\Models\User;
use App\Models\WorkOrderDocument;
use App\Services\Authorization\PermissionResolver;

class StoredFilePolicy
{
    public function __construct(private PermissionResolver $permissions) {}

    public function upload(User $actor, FilePurpose $purpose): bool
    {
        return ! in_array($purpose, [FilePurpose::WorkOrderPdf, FilePurpose::CustomerRequestAttachment, FilePurpose::DemoPdf, FilePurpose::ExecutionAttachment, FilePurpose::CustodyEvidence, FilePurpose::CustodyReceiptPdf, FilePurpose::CertificateSource, FilePurpose::CertificateCandidate, FilePurpose::CertificateFinal, FilePurpose::DiscrepancyEvidence, FilePurpose::ProposalPdf, FilePurpose::ProposalDecisionEvidence], true) && $this->permissions->allows($actor, $purpose->permission());
    }

    public function download(User $actor, StoredFile $file): bool
    {
        $membership = $this->permissions->activeMembership($actor);

        if ($file->purpose === FilePurpose::CustodyReceiptPdf) {
            if (! $membership || $file->tenant_id !== $membership->tenant_id || $file->status !== 'ready') {
                return false;
            }

            $receipt = CustodyReceipt::query()->where('stored_file_id', $file->id)
                ->where('customer_id', $file->customer_id)->whereNotNull('issued_at')->first();

            return $receipt && $actor->can('viewCustodyReceipts', $receipt->serviceCase);
        }

        if ($file->purpose === FilePurpose::WorkOrderPdf) {
            if (! $membership || $file->tenant_id !== $membership->tenant_id || $file->status !== 'ready') {
                return false;
            }
            $doc = WorkOrderDocument::whereStoredFileId($file->id)->where('customer_id', $file->customer_id)->first();

            return $doc && in_array($doc->revision->status, ['released', 'superseded'], true) && $actor->can('view', $doc->revision->workOrder);
        }
        if ($membership && $file->tenant_id === $membership->tenant_id && $file->status === 'ready' && $file->purpose === FilePurpose::CustomerRequestAttachment) {
            $request = CustomerRequest::query()->where('customer_id', $file->customer_id)
                ->whereHas('files', fn ($files) => $files->whereKey($file->id))->first();

            return $request && $actor->can('view', $request);
        }

        if ($membership && $file->tenant_id === $membership->tenant_id && $file->status === 'ready' && $file->purpose === FilePurpose::DiscrepancyEvidence) {
            $event = DiscrepancyEvent::query()->where('customer_id', $file->customer_id)->where('evidence_file_id', $file->id)->with('discrepancy.workOrder')->first();

            return $event && $actor->can('view', $event->discrepancy->workOrder);
        }

        if ($membership && $file->tenant_id === $membership->tenant_id && $file->status === 'ready' && $file->purpose === FilePurpose::ExecutionAttachment) {
            $attachment = ExecutionAttachment::query()->where('customer_id', $file->customer_id)->where('stored_file_id', $file->id)->first();

            return $attachment && $actor->can('view', $attachment->item);
        }

        if ($membership && $file->tenant_id === $membership->tenant_id && $file->status === 'ready' && $file->purpose === FilePurpose::CustodyEvidence) {
            $event = CustodyHistory::query()->where('customer_id', $file->customer_id)->where('evidence_file_id', $file->id)->first();

            return $event && $actor->can('view', $event);
        }

        if ($membership && $file->tenant_id === $membership->tenant_id && $file->status === 'ready' && in_array($file->purpose, [FilePurpose::CertificateSource, FilePurpose::CertificateCandidate, FilePurpose::CertificateFinal], true)) {
            $link = CertificateRevisionFile::query()->where('customer_id', $file->customer_id)->where('stored_file_id', $file->id)->with('revision.certificate')->first();

            return $link && $actor->can('view', $link->revision->certificate)
                && (in_array($file->purpose, [FilePurpose::CertificateSource, FilePurpose::CertificateCandidate], true)
                    || (in_array($link->revision->status, ['published', 'superseded', 'cancelled'], true) && $link->revision->final_pdf_file_id === $file->id));
        }

        if ($membership && $file->tenant_id === $membership->tenant_id && $file->status === 'ready' && $file->purpose === FilePurpose::ProposalDecisionEvidence) {
            $decision = ProposalDecision::query()->where('customer_id', $file->customer_id)->where('evidence_file_id', $file->id)->with('revision.proposal')->first();

            return $decision && $actor->can('view', $decision->revision->proposal);
        }

        if ($membership && $file->tenant_id === $membership->tenant_id && $file->status === 'ready' && $file->purpose === FilePurpose::ProposalPdf) {
            $revision = ProposalRevision::query()->where('customer_id', $file->customer_id)->where('pdf_file_id', $file->id)->where('status', '<>', 'draft')->whereNotNull('formalized_at')->with('proposal')->first();

            return $revision && $actor->can('view', $revision->proposal);
        }

        return $membership !== null && $file->tenant_id === $membership->tenant_id
            && $file->customer_id === null && $file->status === 'ready'
            && $this->upload($actor, $file->purpose);
    }
}
