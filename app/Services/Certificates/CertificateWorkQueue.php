<?php

namespace App\Services\Certificates;

use App\Enums\ExecutionItemStatus;
use App\Enums\PermissionKey;
use App\Models\Certificate;
use App\Models\ServiceExecutionItem;
use App\Models\User;
use App\Services\Authorization\TechnicalAuthorizationResolver;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class CertificateWorkQueue
{
    public const DRAFT_STATES = ['not_started' => 'Não iniciados', 'draft' => 'Em elaboração', 'returned' => 'Devolvidos para correção'];

    public array $states;

    public function __construct(private User $actor, bool $draftsOnly = false)
    {
        $gate = Gate::forUser($actor);
        $states = $gate->allows('create', Certificate::class) ? self::DRAFT_STATES : [];
        if (! $draftsOnly && $gate->allows('viewAny', Certificate::class)) {
            foreach ([
                [PermissionKey::CertificatesReview, 'to_check', 'Para conferir'],
                [PermissionKey::CertificatesApprove, 'my_approval', 'Para aprovar'],
                [PermissionKey::CertificatesPublish, 'approved', 'Para publicar'],
            ] as [$permission, $state, $label]) {
                if ($actor->hasPermission($permission)) {
                    $states[$state] = $label;
                }
            }
        }
        $this->states = $states;
    }

    public static function obligations(): Builder
    {
        return ServiceExecutionItem::query()
            ->where('status', ExecutionItemStatus::Performed)
            ->where('requires_document', true)
            ->whereDoesntHave('activeDocumentDispositions');
    }

    public static function filterWorkflow(Builder $query, string $value, User $actor): Builder
    {
        if ($value === 'my_approval') {
            if (app(TenantContext::class)->tenant()->usesProfileCertificateApproval()) {
                return $actor->hasPermission(PermissionKey::CertificatesApprove)
                    ? self::filterWorkflow($query, 'to_approve', $actor)
                    : $query->whereRaw('1 = 0');
            }

            $grants = app(TechnicalAuthorizationResolver::class)->eligibleApprovals($actor)
                ->join('service_execution_items as approval_item', fn ($join) => $join->on('approval_item.tenant_id', '=', 'technical_authorizations.tenant_id')->on('approval_item.service_id', '=', 'technical_authorizations.service_id'))
                ->whereColumn('approval_item.id', 'certificate_revisions.execution_item_id')
                ->whereColumn('approval_item.customer_id', 'certificate_revisions.customer_id')
                ->whereColumn('technical_authorizations.tenant_id', 'certificate_revisions.tenant_id')
                ->whereRaw('CAST(technical_authorizations.classification AS BINARY) = CAST(certificate_revisions.classification AS BINARY)')->selectRaw('1');

            return $query->whereHas('workingRevision', fn (Builder $revision) => $revision
                ->where('status', 'awaiting_approval')->whereNotNull('checked_event_id')->whereExists($grants->toBase()));
        }

        return $query->whereHas('workingRevision', fn (Builder $revision) => match ($value) {
            'to_check' => $revision->where('status', 'awaiting_approval')->whereNull('checked_event_id'),
            'to_approve' => $revision->where('status', 'awaiting_approval')->whereNotNull('checked_event_id'),
            default => $revision->where('status', $value),
        });
    }

    /** Resolve a single stage per item, prioritizing returned revisions. */
    private function stages(): QueryBuilder
    {
        $items = self::obligations()->select('service_execution_items.id as item_id');
        $cases = [];
        if (isset($this->states['not_started'])) {
            $items->withExists('certificates');
            $cases[] = "WHEN NOT certificates_exists THEN 'not_started'";
        }
        foreach (['returned', 'draft', 'to_check', 'my_approval', 'approved'] as $state) {
            if (isset($this->states[$state])) {
                $items->withExists(["certificates as has_{$state}" => fn (Builder $query) => self::filterWorkflow($query, $state, $this->actor)]);
                $cases[] = "WHEN has_{$state} THEN '{$state}'";
            }
        }

        return DB::query()->fromSub($items, 'flags')->select('item_id')
            ->selectRaw(($cases ? 'CASE '.implode(' ', $cases).' END' : 'NULL').' AS queue_state');
    }

    public function query(): Builder
    {
        return ServiceExecutionItem::query()
            ->joinSub($this->stages(), 'stages', 'stages.item_id', '=', 'service_execution_items.id')
            ->whereNotNull('stages.queue_state')
            ->select(['service_execution_items.*', 'stages.queue_state']);
    }

    public function counts(): array
    {
        $counts = DB::query()->fromSub($this->stages(), 'stages')->whereNotNull('queue_state')
            ->selectRaw('queue_state, COUNT(*) AS total')->groupBy('queue_state')->pluck('total', 'queue_state');

        return array_replace(array_fill_keys(array_keys($this->states), 0), $counts->all());
    }

    public static function search(Builder $query, string $search): Builder
    {
        $pattern = '%'.$search.'%';

        return $query->where(fn (Builder $items) => $items
            ->whereHas('execution.workOrder.customer', fn ($customer) => $customer->where('legal_name', 'like', $pattern))
            ->orWhereHas('execution.workOrder.number', fn ($number) => $number->where('display_number', 'like', $pattern))
            ->orWhere('service_snapshot->name', 'like', $pattern)
            ->orWhere('asset_snapshot->tag', 'like', $pattern)
            ->orWhere('asset_snapshot->name', 'like', $pattern)
            ->orWhere('asset_snapshot->internal_code', 'like', $pattern)
            ->orWhere('asset_snapshot->serial_number', 'like', $pattern));
    }
}
