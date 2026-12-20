<?php

namespace App\Services\Proposals;

use App\Enums\FilePurpose;
use App\Models\ProposalRevision;
use App\Services\Files\PrivateFileContents;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final readonly class SharedProposalPdf
{
    public function __construct(private PrivateFileContents $files) {}

    public static function permitted(string $slug): bool
    {
        return app()->runningUnitTests() || (app()->environment('local') && config('ui.preview_enabled') && str_starts_with($slug, 'ui-preview-'));
    }

    public static function origin(): string
    {
        $url = rtrim((string) config('services.proposal_origin'), '/');
        if (app()->environment('local') && $url === 'http://send.test') {
            $url = 'https://send.test';
        }
        if (! preg_match('~\Ahttps://[a-zA-Z0-9.-]+(?::[0-9]{1,5})?\z~', $url) || ! filter_var($url, FILTER_VALIDATE_URL)) {
            throw ValidationException::withMessages(['document' => 'Configure uma origem pública HTTPS para as propostas.']);
        }

        return $url;
    }

    // Public boundary. Only a random bearer capability can select the document.
    public function open(#[\SensitiveParameter] string $token): string
    {
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/', $token), 404);
        $row = DB::table('proposal_share_links as l')->where('l.digest', hash('sha256', $token))->whereNull('l.revoked_at')
            ->join('tenants as t', 't.id', '=', 'l.tenant_id')->where('t.status', 'active')
            ->join('customers as c', 'c.id', '=', 'l.customer_id')->whereColumn('c.tenant_id', 'l.tenant_id')
            ->join('proposals as p', 'p.id', '=', 'l.proposal_id')->whereColumn('p.tenant_id', 'l.tenant_id')->whereColumn('p.customer_id', 'l.customer_id')
            ->whereColumn('p.current_revision_id', 'l.revision_id')
            ->join('proposal_revisions as r', 'r.id', '=', 'l.revision_id')->whereColumn('r.tenant_id', 'l.tenant_id')
            ->whereColumn('r.customer_id', 'l.customer_id')->whereColumn('r.proposal_id', 'l.proposal_id')
            ->whereNotNull('r.formalized_at')->whereIn('r.status', ['awaiting_approval', 'approved', 'rejected'])
            ->whereColumn('r.content_hash', 'l.content_hash')->whereColumn('r.pdf_file_id', 'l.pdf_file_id')
            ->join('stored_files as f', 'f.id', '=', 'l.pdf_file_id')->whereColumn('f.tenant_id', 'l.tenant_id')
            ->whereColumn('f.customer_id', 'l.customer_id')->whereColumn('f.sha256', 'l.sha256')
            ->where('f.purpose', FilePurpose::ProposalPdf->value)->where('f.mime_type', 'application/pdf')->where('f.status', 'ready')
            ->first(['t.slug', 't.timezone', 'r.valid_until', 'r.snapshot', 'l.content_hash', 'l.tenant_id', 'l.customer_id', 'l.proposal_id', 'l.revision_id',
                'f.identifier', 'f.disk', 'f.storage_key', 'f.size_bytes', 'f.sha256']);
        abort_unless($row && self::permitted($row->slug) && $row->valid_until >= now($row->timezone)->toDateString(), 404);
        $snapshot = json_decode($row->snapshot, true, flags: JSON_THROW_ON_ERROR);
        abort_unless(hash_equals($row->content_hash, ProposalSnapshot::hash($snapshot)) && $snapshot['terms']['valid_until'] === $row->valid_until
            && $snapshot['issuer']['id'] === $row->tenant_id && $snapshot['customer']['id'] === $row->customer_id
            && $snapshot['proposal_id'] === $row->proposal_id && $snapshot['revision_id'] === $row->revision_id, 404);

        return $this->files->read($row->tenant_id, $row->identifier, $row->disk, $row->storage_key, $row->size_bytes, $row->sha256);
    }

    public function verify(ProposalRevision $revision, ?ProposalRevision $verified = null): void
    {
        $file = $revision->pdfFile;
        $snapshot = $revision->snapshot;
        try {
            abort_unless($file && $file->customer_id === $revision->customer_id && $file->purpose === FilePurpose::ProposalPdf
                && $file->status === 'ready' && $file->mime_type === 'application/pdf' && $revision->formalized_at
                && $snapshot && $revision->content_hash === ProposalSnapshot::hash($snapshot)
                && $snapshot['terms']['valid_until'] === $revision->valid_until->toDateString()
                && $snapshot['issuer']['id'] === $revision->tenant_id && $snapshot['customer']['id'] === $revision->customer_id
                && $snapshot['proposal_id'] === $revision->proposal_id && $snapshot['revision_id'] === $revision->id, 404);
            if ($verified) {
                // The bytes were checked before taking the tenant lock, including on remote disks.
                abort_unless($revision->id === $verified->id && $revision->content_hash === $verified->content_hash
                    && $file->getRawOriginal() === $verified->pdfFile->getRawOriginal(), 404);

                return;
            }
            $this->files->read($file->tenant_id, $file->identifier, $file->disk, $file->storage_key, $file->size_bytes, $file->sha256);
        } catch (Throwable) {
            throw ValidationException::withMessages(['document' => 'Não foi possível confirmar a integridade do PDF oficial.']);
        }
    }
}
