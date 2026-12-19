<?php

namespace App\Services\Portal;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Files\PrivateFileContents;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class PortalCertificates
{
    public function __construct(private PortalAccess $access, private PrivateFileContents $contents, private ActivityRecorder $audit) {}

    public function list(User $actor, Tenant $tenant, stdClass $selection): LengthAwarePaginator
    {
        $link = $this->link($actor, $tenant, $selection);

        return $this->published($link)
            ->select('revision.id', 'number.display_number as number', 'revision.revision_no', 'revision.issue_date')
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(revision.asset_snapshot, '$.tag')) AS tag")
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(revision.asset_snapshot, '$.name')) AS asset_name")
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(revision.service_snapshot, '$.name')) AS service_name")
            ->orderByDesc('revision.issue_date')->orderByDesc('revision.id')->paginate(15);
    }

    public function download(User $actor, Tenant $tenant, stdClass $selection, int $revisionId): array
    {
        $link = $this->link($actor, $tenant, $selection);
        $file = $this->file($link, $revisionId);
        $bytes = $this->contents->read($link->tenant_id, $file->identifier, $file->disk, $file->storage_key, $file->size_bytes, $file->sha256);

        // Revalidate the exact link, version and published file under the same
        // tenant lock used by revocation and publication, immediately before delivery.
        DB::transaction(function () use ($actor, $tenant, $selection, $revisionId, $file) {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $link = $this->link($actor, $tenant, $selection);
            $current = $this->file($link, $revisionId);
            abort_unless($current->file_id === $file->file_id && hash_equals($current->sha256, $file->sha256), 404);
            $this->audit->portal($actor, $tenant, $link->customer_id, $link->id, 'portal.certificate_downloaded', 'certificate_revision', $revisionId, ['stored_file_id' => $current->file_id]);
        });

        return [$file->number, $file->revision_no, $bytes];
    }

    private function link(User $actor, Tenant $tenant, stdClass $selection): stdClass
    {
        $link = $this->access->links($actor, $tenant)->where('link.id', $selection->id)->where('link.access_version', $selection->access_version)->first();
        abort_unless($link !== null, 404);

        return $link;
    }

    private function file(stdClass $link, int $revisionId): stdClass
    {
        $file = $this->published($link)->where('revision.id', $revisionId)
            ->select('file.id as file_id', 'file.identifier', 'file.disk', 'file.storage_key', 'file.size_bytes', 'file.sha256', 'number.display_number as number', 'revision.revision_no')->first();
        abort_unless($file !== null, 404);

        return $file;
    }

    /** Portal-specific read boundary: the resolved link supplies both owner keys. */
    private function published(stdClass $link): Builder
    {
        return DB::table('certificate_revisions as revision')
            ->join('certificates as certificate', function (JoinClause $join) {
                $join->on('certificate.tenant_id', '=', 'revision.tenant_id')
                    ->on('certificate.customer_id', '=', 'revision.customer_id')
                    ->on('certificate.id', '=', 'revision.certificate_id')
                    ->on('certificate.current_published_revision_id', '=', 'revision.id');
            })
            ->join('document_numbers as number', function (JoinClause $join) {
                $join->on('number.tenant_id', '=', 'certificate.tenant_id')->on('number.id', '=', 'certificate.document_number_id');
            })
            ->join('certificate_revision_files as revision_file', function (JoinClause $join) {
                $join->on('revision_file.tenant_id', '=', 'revision.tenant_id')->on('revision_file.customer_id', '=', 'revision.customer_id')
                    ->on('revision_file.certificate_revision_id', '=', 'revision.id')->on('revision_file.stored_file_id', '=', 'revision.final_pdf_file_id');
            })
            ->join('stored_files as file', function (JoinClause $join) {
                $join->on('file.tenant_id', '=', 'revision.tenant_id')->on('file.customer_id', '=', 'revision.customer_id')
                    ->on('file.id', '=', 'revision.final_pdf_file_id')->on('file.sha256', '=', 'revision.pdf_sha256');
            })
            ->where('revision.tenant_id', $link->tenant_id)->where('revision.customer_id', $link->customer_id)
            ->where('revision.status', 'published')->where('number.state', 'assigned')->where('number.document_type', 'certificate')
            ->where('revision_file.purpose', 'final_pdf')->where('file.purpose', 'certificate_final')->where('file.status', 'ready')->where('file.mime_type', 'application/pdf');
    }
}
