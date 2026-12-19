<?php

namespace App\Models\Builders;

final class CertificateBuilder extends ExecutionRecordBuilder
{
    public function attachNumber(int $numberId): int
    {
        return $this->whereNull('document_number_id')->toBase()->update(['document_number_id' => $numberId, 'updated_at' => now('UTC')]);
    }

    public function markPublished(int $revisionId): int
    {
        return $this->whereNull('current_published_revision_id')->whereNotNull('document_number_id')
            ->toBase()->update(['current_published_revision_id' => $revisionId, 'updated_at' => now('UTC')]);
    }
}
