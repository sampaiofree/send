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

    public function list(User $actor, Tenant $tenant, stdClass $selection, array $filters = []): LengthAwarePaginator
    {
        $link = $this->access->revalidate($actor, $tenant, $selection);
        $query = ($filters['view'] ?? null) === 'history'
            ? $this->documented($link)->whereIn('revision.status', ['superseded', 'cancelled'])
            : $this->published($link);
        $this->filter($query, $filters, $tenant);

        return $this->projection($query)->orderByDesc('revision.issue_date')->orderByDesc('revision.id')->paginate(15)->withQueryString();
    }

    public function forAsset(User $actor, Tenant $tenant, stdClass $selection, int $assetId): LengthAwarePaginator
    {
        $link = $this->access->revalidate($actor, $tenant, $selection);

        return $this->projection($this->documented($link)->where('revision.asset_snapshot->id', $assetId))
            ->orderByDesc('revision.issue_date')->orderByDesc('revision.id')->paginate(15)->withQueryString();
    }

    public function detail(User $actor, Tenant $tenant, stdClass $selection, int $revisionId): array
    {
        $link = $this->access->revalidate($actor, $tenant, $selection);
        $document = $this->projection($this->documented($link)->where('revision.id', $revisionId))->first();
        abort_unless($document, 404);
        $history = $this->projection($this->documented($link)->where('certificate.id', $document->certificate_id))->orderByDesc('revision.revision_no')->get();

        return [$document, $history];
    }

    private function projection(Builder $query): Builder
    {
        return $query->select('revision.id', 'certificate.id as certificate_id', 'certificate.document_kind', 'number.display_number as number', 'revision.revision_no', 'revision.status', 'revision.issue_date', 'revision.performed_on', 'revision.next_due_date')
            ->selectRaw("JSON_EXTRACT(revision.asset_snapshot, '$.id') AS asset_id")
            ->selectRaw("NULLIF(JSON_UNQUOTE(JSON_EXTRACT(revision.asset_snapshot, '$.tag')), 'null') AS tag")
            ->selectRaw("NULLIF(JSON_UNQUOTE(JSON_EXTRACT(revision.asset_snapshot, '$.name')), 'null') AS asset_name")
            ->selectRaw("NULLIF(JSON_UNQUOTE(JSON_EXTRACT(revision.asset_snapshot, '$.serial_number')), 'null') AS serial_number")
            ->selectRaw("NULLIF(JSON_UNQUOTE(JSON_EXTRACT(revision.asset_snapshot, '$.internal_code')), 'null') AS asset_code")
            ->selectRaw("NULLIF(JSON_UNQUOTE(JSON_EXTRACT(revision.asset_snapshot, '$.installation.name')), 'null') AS installation")
            ->selectRaw("NULLIF(JSON_UNQUOTE(JSON_EXTRACT(revision.asset_snapshot, '$.sector.name')), 'null') AS sector")
            ->selectRaw("NULLIF(JSON_UNQUOTE(JSON_EXTRACT(revision.asset_snapshot, '$.location_detail')), 'null') AS location_detail")
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(revision.service_snapshot, '$.name')) AS service_name")
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(revision.service_snapshot, '$.work_order_number')) AS work_order_number");
    }

    private function filter(Builder $query, array $filters, Tenant $tenant): void
    {
        if (filled($filters['q'] ?? null)) {
            $search = '%'.$filters['q'].'%';
            $query->where(fn ($match) => $match->where('number.display_number', 'like', $search)
                ->orWhere('revision.asset_snapshot->tag', 'like', $search)
                ->orWhere('revision.asset_snapshot->serial_number', 'like', $search)
                ->orWhere('revision.asset_snapshot->name', 'like', $search)
                ->orWhere('revision.asset_snapshot->internal_code', 'like', $search)
                ->orWhere('revision.service_snapshot->work_order_number', 'like', $search));
        }
        foreach (['tag' => 'revision.asset_snapshot->tag', 'serial' => 'revision.asset_snapshot->serial_number', 'os' => 'revision.service_snapshot->work_order_number'] as $key => $column) {
            if (filled($filters[$key] ?? null)) {
                $query->where($column, 'like', '%'.$filters[$key].'%');
            }
        }
        if (filled($filters['location'] ?? null)) {
            $search = '%'.$filters['location'].'%';
            $query->where(fn ($match) => $match->where('revision.asset_snapshot->installation->name', 'like', $search)
                ->orWhere('revision.asset_snapshot->sector->name', 'like', $search)
                ->orWhere('revision.asset_snapshot->location_detail', 'like', $search)
                ->orWhere('revision.customer_snapshot->address->street', 'like', $search)
                ->orWhere('revision.customer_snapshot->address->city', 'like', $search));
        }
        if (filled($filters['due_from'] ?? null)) {
            $query->where('revision.next_due_date', '>=', $filters['due_from']);
        }
        if (filled($filters['due_to'] ?? null)) {
            $query->where('revision.next_due_date', '<=', $filters['due_to']);
        }
        $today = now($tenant->timezone)->toDateString();
        match ($filters['due_state'] ?? null) {
            'overdue' => $query->where('revision.next_due_date', '<', $today),
            'due_today' => $query->where('revision.next_due_date', $today),
            'upcoming' => $query->where('revision.next_due_date', '>', $today),
            'undefined' => $query->whereNull('revision.next_due_date'),
            default => null,
        };
    }

    public function download(User $actor, Tenant $tenant, stdClass $selection, int $revisionId): array
    {
        $link = $this->access->revalidate($actor, $tenant, $selection);
        $file = $this->file($link, $revisionId);
        $bytes = $this->contents->read($link->tenant_id, $file->identifier, $file->disk, $file->storage_key, $file->size_bytes, $file->sha256);

        // Revalidate the exact link, version and published file under the same
        // tenant lock used by revocation and publication, immediately before delivery.
        DB::transaction(function () use ($actor, $tenant, $selection, $revisionId, $file) {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $link = $this->access->revalidate($actor, $tenant, $selection);
            $current = $this->file($link, $revisionId);
            abort_unless($current->file_id === $file->file_id && hash_equals($current->sha256, $file->sha256), 404);
            $this->audit->portal($actor, $tenant, $link->customer_id, $link->id, 'portal.certificate_downloaded', 'certificate_revision', $revisionId, ['stored_file_id' => $current->file_id]);
        });

        return [$file->number, $file->revision_no, $bytes];
    }

    public function file(stdClass $link, int $revisionId): stdClass
    {
        $file = $this->published($link)->where('revision.id', $revisionId)
            ->select('file.id as file_id', 'file.identifier', 'file.disk', 'file.storage_key', 'file.size_bytes', 'file.sha256', 'number.display_number as number', 'revision.revision_no')->first();
        abort_unless($file !== null, 404);

        return $file;
    }

    /** Portal-specific read boundary: the resolved link supplies both owner keys. */
    private function published(stdClass $link): Builder
    {
        return $this->documented($link)->where('revision.status', 'published')->whereColumn('certificate.current_published_revision_id', 'revision.id');
    }

    private function documented(stdClass $link): Builder
    {
        return DB::table('certificate_revisions as revision')
            ->join('certificates as certificate', function (JoinClause $join) {
                $join->on('certificate.tenant_id', '=', 'revision.tenant_id')
                    ->on('certificate.customer_id', '=', 'revision.customer_id')
                    ->on('certificate.id', '=', 'revision.certificate_id');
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
            ->where(fn ($query) => $query->where(fn ($current) => $current->where('revision.status', 'published')->whereColumn('certificate.current_published_revision_id', 'revision.id'))
                ->orWhereIn('revision.status', ['superseded', 'cancelled']))->where('number.state', 'assigned')->whereColumn('number.document_type', 'certificate.document_kind')
            ->where('revision_file.purpose', 'final_pdf')->where('file.purpose', 'certificate_final')->where('file.status', 'ready')->where('file.mime_type', 'application/pdf');
    }
}
