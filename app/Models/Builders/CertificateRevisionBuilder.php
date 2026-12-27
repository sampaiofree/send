<?php

namespace App\Models\Builders;

use Illuminate\Auth\Access\AuthorizationException;

class CertificateRevisionBuilder extends TenantBuilder
{
    protected function assertMutableColumns(array $columns): void
    {
        parent::assertMutableColumns($columns);
        throw_unless(array_diff($columns, ['asset_snapshot', 'technical_snapshot', 'issue_date', 'next_due_date', 'due_date_source', 'recurrence_value', 'recurrence_unit', 'due_date_notes', 'content_hash', 'updated_at']) === [], AuthorizationException::class);
        $this->callScope(fn () => $this->where('status', 'draft'));
    }

    public function synchronizeExecution(array $values): int
    {
        throw_unless(isset($values['technical_record_id'], $values['content_hash'])
            && ! array_diff(array_keys($values), ['technical_record_id', 'technical_snapshot', 'next_due_date', 'due_date_source', 'recurrence_value', 'recurrence_unit', 'due_date_notes', 'content_hash']), AuthorizationException::class);

        return $this->where('status', 'draft')->where('revision_no', 0)->where('origin', 'internal')
            ->toBase()->update($values + ['updated_at' => now('UTC')->format('Y-m-d H:i:s.u')]);
    }

    public function transition(string $from, string $to, array $values = []): int
    {
        $valid = match ([$from, $to]) {
            ['draft', 'awaiting_approval'] => array_keys($values) === ['candidate_file_id'] && $values['candidate_file_id'] > 0,
            ['awaiting_approval', 'awaiting_approval'] => array_keys($values) === ['checked_event_id'] && $values['checked_event_id'] > 0,
            ['awaiting_approval', 'returned'] => $values === [],
            ['awaiting_approval', 'approved'] => array_keys($values) === ['approved_event_id'] && $values['approved_event_id'] > 0,
            ['published', 'cancelled'] => $values === [],
            ['published', 'superseded'] => array_keys($values) === ['superseded_by_revision_id'] && $values['superseded_by_revision_id'] > 0,
            ['approved', 'awaiting_approval'] => $values === ['approved_event_id' => null],
            ['approved', 'published'] => array_keys($values) === ['final_pdf_file_id', 'pdf_sha256', 'published_at', 'published_by_membership_id'],
            ['returned', 'draft'], ['approved', 'draft'] => $values === ['candidate_file_id' => null, 'checked_event_id' => null, 'approved_event_id' => null],
            default => false,
        };
        throw_unless($valid, AuthorizationException::class);

        return $this->where('status', $from)->toBase()->update($values + ['status' => $to, 'updated_at' => now('UTC')->format('Y-m-d H:i:s.u')]);
    }

    public function prepareIdentification(?int $templateId, string $token, string $url, string $contentHash): int
    {
        return $this->where('status', 'draft')->whereNull('public_token')->toBase()->update([
            'template_version_id' => $templateId, 'public_token' => $token, 'verification_url' => $url,
            'content_hash' => $contentHash, 'updated_at' => now('UTC')->format('Y-m-d H:i:s.u'),
        ]);
    }

    public function attachSource(int $fileId, string $sha256, string $status, string $identityHash, string $contentHash): int
    {
        throw_unless(in_array($status, ['ready', 'requires_treatment'], true), AuthorizationException::class);

        return $this->where('status', 'draft')->where('generation_mode', 'imported')->whereNotNull('public_token')->toBase()->update([
            'source_pdf_file_id' => $fileId, 'source_pdf_sha256' => $sha256, 'source_identity_hash' => $identityHash, 'import_status' => $status,
            'content_hash' => $contentHash, 'updated_at' => now('UTC')->format('Y-m-d H:i:s.u'),
        ]);
    }

    public function forceDelete()
    {
        throw new AuthorizationException;
    }

    public function delete()
    {
        throw new AuthorizationException;
    }

    public function insert(array $values): bool
    {
        throw new AuthorizationException;
    }
}
