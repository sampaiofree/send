<?php

namespace App\Models\Builders;

final class CertificateBuilder extends ExecutionRecordBuilder
{
    public function attachNumber(int $numberId): int
    {
        return $this->whereNull('document_number_id')->toBase()->update(['document_number_id' => $numberId, 'updated_at' => now('UTC')]);
    }

    public function clearPublished(int $revisionId): int
    {
        return $this->where('current_published_revision_id', $revisionId)->toBase()->update(['current_published_revision_id' => null, 'updated_at' => now('UTC')]);
    }

    public function markPublished(int $revisionId, ?int $expectedPreviousId = null): int
    {
        return $this->where('current_published_revision_id', $expectedPreviousId)->whereNotNull('document_number_id')
            ->toBase()->update(['current_published_revision_id' => $revisionId, 'updated_at' => now('UTC')]);
    }
}
