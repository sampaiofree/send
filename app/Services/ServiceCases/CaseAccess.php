<?php

namespace App\Services\ServiceCases;

use App\Enums\CustomerRequestStatus;
use App\Enums\PermissionKey;
use App\Enums\WorkOrderStatus;
use App\Models\Asset;
use App\Models\CaseEquipment;
use App\Models\Certificate;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\ProposalRevision;
use App\Models\ServiceCase;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

final readonly class CaseAccess
{
    public bool $requests;

    public bool $commercial;

    public bool $orders;

    public bool $drafts;

    public bool $planning;

    public function __construct(private User $actor)
    {
        $this->requests = $actor->can('viewAny', CustomerRequest::class);
        $this->commercial = $actor->can('viewAny', Proposal::class);
        $this->orders = $actor->can('viewAny', WorkOrder::class);
        $this->drafts = $this->orders && $actor->can('canViewDrafts', WorkOrder::class);
        $this->planning = $this->orders && ($this->drafts || $actor->can(PermissionKey::WorkOrdersRevise->value));
    }

    public function visible(Builder $query): Builder
    {
        return $query->where(function ($q) {
            $q->whereRaw('1=0');
            if ($this->requests) {
                $q->orWhereNotNull('customer_request_id');
            }
            if ($this->commercial) {
                $q->orWhereNotNull('proposal_id');
            }
            if ($this->orders) {
                $q->orWhereHas('workOrder', $this->order(...));
            }
        });
    }

    /** Match the latest document without exposing cancellations in another area. */
    public function cancelled(Builder $query): Builder
    {
        return $query->where(function (Builder $cases) {
            $cases->whereRaw('1=0');
            if ($this->requests) {
                $cases->orWhere(fn ($q) => $q->whereNull('proposal_id')->whereNull('work_order_id')
                    ->whereHas('customerRequest', fn ($request) => $request->where('status', CustomerRequestStatus::Cancelled)));
            }
            if ($this->commercial) {
                $cases->orWhere(fn ($q) => $q->whereNull('work_order_id')
                    ->whereHas('proposal', fn ($proposal) => $proposal->whereNotNull('cancelled_at')));
            }
            if ($this->orders) {
                $cases->orWhereHas('workOrder', fn ($order) => $this->order($order)->where('operational_status', WorkOrderStatus::Cancelled));
            }
        });
    }

    public function order($query)
    {
        return $query->when(! $this->drafts, fn ($q) => $q->whereNotNull('current_released_revision_id'));
    }

    public function relations(): array
    {
        $with = ['customer', 'owner.user'];
        if ($this->requests) {
            $with[] = 'customerRequest.items';
        }
        if ($this->commercial) {
            array_push($with, 'proposal.number', 'proposal.currentRevision.items', 'proposal.draftRevision.items');
        }
        if ($this->orders) {
            $with['workOrder'] = fn ($q) => $this->order($q)->with(['coordinator.user', 'number', 'releasedRevision.items', ...($this->planning ? ['draftRevision.items'] : [])]);
        }

        return $with;
    }

    /** Keep the work queue ordered by changes the current profile may see. */
    public function withActivity(Builder $query): Builder
    {
        $times = ['service_cases.created_at', 'service_cases.closed_at'];
        if ($this->commercial || $this->planning) {
            $times[] = 'service_cases.updated_at';
        }
        if ($this->requests) {
            $times[] = '(select updated_at from customer_requests where tenant_id = service_cases.tenant_id and id = service_cases.customer_request_id)';
        }
        if ($this->commercial) {
            $times[] = '(select cancelled_at from proposals where tenant_id = service_cases.tenant_id and id = service_cases.proposal_id)';
            $times[] = '(select max(updated_at) from proposal_revisions where tenant_id = service_cases.tenant_id and proposal_id = service_cases.proposal_id)';
        }
        if ($this->orders) {
            $states = $this->planning ? '' : " and status in ('released','superseded')";
            $times[] = "(select max(updated_at) from work_order_revisions where tenant_id = service_cases.tenant_id and work_order_id = service_cases.work_order_id{$states})";
            $visible = $this->drafts ? '' : ' and current_released_revision_id is not null';
            $times[] = "(select updated_at from work_orders where tenant_id = service_cases.tenant_id and id = service_cases.work_order_id{$visible})";
        }
        $values = array_map(fn ($time) => "coalesce({$time}, service_cases.created_at)", $times);

        return $query->select('service_cases.*')->selectRaw('greatest('.implode(', ', $values).') as last_activity');
    }

    public function search(Builder $query, string $search): Builder
    {
        $like = '%'.$search.'%';
        $asset = fn ($q) => $q->where(fn ($q) => $q->where('tag', 'like', $like)->orWhere('serial_number', 'like', $like));

        return $query->where(function ($q) use ($like, $asset) {
            $q->where('display_number', 'like', $like)->orWhereHas('customer', fn ($q) => $q->where(fn ($q) => $q->where('legal_name', 'like', $like)->orWhere('trade_name', 'like', $like)));
            if ($this->requests) {
                $q->orWhereHas('customerRequest.items.asset', $asset);
            }
            if ($this->commercial) {
                $q->orWhereHas('proposal.number', fn ($q) => $q->where('display_number', 'like', $like))->orWhereHas('proposal.revisions.items.asset', $asset);
            }
            if ($this->orders) {
                $q->orWhereHas('workOrder', fn ($q) => $this->order($q)->where(fn ($q) => $q->whereHas('number', fn ($q) => $q->where('display_number', 'like', $like))
                    ->orWhereHas('revisions', fn ($q) => $q->when(! $this->planning, fn ($q) => $q->whereIn('status', ['released', 'superseded']))
                        ->whereHas('items', fn ($q) => $q->whereIn('asset_id', Asset::query()->select('id')->where($asset))))));
            }
        });
    }

    public static function canStartReceipt(ServiceCase $case, ?Proposal $proposal, ?WorkOrder $order): bool
    {
        return $case->allowsChanges() && $proposal && ! $order && ! $case->customer_request_id
            && Gate::allows('create', CustomerRequest::class) && Gate::allows(PermissionKey::CustodyRecord->value)
            && Proposal::whereKey($proposal->id)->pendingFirstAcceptance()->exists();
    }

    public static function equipmentSource(ServiceCase $case, ?CustomerRequest $request, ?Proposal $proposal, ?WorkOrder $order): array
    {
        if ($case->work_order_id) {
            return [$order, $order?->releasedRevision ?? $order?->initialRevision];
        }
        if ($case->proposal_id) {
            return [$proposal, $proposal?->draftRevision ?? $proposal?->currentRevision];
        }

        return [$request, $request];
    }

    /** Custody operators can see equipment allocated to the request without commercial terms. */
    public static function receiptRevision(ServiceCase $case, CustomerRequest $request): ?ProposalRevision
    {
        if ($case->work_order_id || ! $case->proposal_id || $case->customer_request_id !== $request->id || Gate::denies('receive', $request)) {
            return null;
        }

        $proposal = $request->proposals()->whereKey($case->proposal_id)->where('proposals.customer_id', $case->customer_id)
            ->first(['proposals.id', 'proposals.current_revision_id']);

        return $proposal?->draftRevision()->first(['id']) ?? $proposal?->currentRevision()->first(['id']);
    }

    public static function mayLink(ServiceCase $case, CustomerRequest|Proposal|WorkOrder|null $source): bool
    {
        return $source && $case->allowsChanges() && (Gate::allows('update', $source)
            || (! ($source instanceof Proposal) && Gate::allows('receive', $source))
            || ($source instanceof WorkOrder && Gate::allows('recordExecution', $source)));
    }

    public static function tabs(?CustomerRequest $request, ?WorkOrder $order, bool $direct, ?Proposal $proposal = null): array
    {
        $tabs = ['atendimento' => 'Atendimento'];
        if ($order || ($request && Gate::any(['recordCustody', 'update'], $request)) || $direct || ($proposal && Gate::allows('assignEquipment', $proposal))) {
            $tabs['recebimento'] = 'Equipamentos';
        }
        if ($order) {
            $tabs['execucao'] = 'Execução';
            if (Gate::allows('viewAny', Certificate::class)) {
                $tabs['certificados'] = 'Certificados e laudos';
            }
        }

        return $tabs + ['documentos' => 'Documentos', 'historico' => 'Histórico'];
    }

    public static function stageLabel(?CustomerRequest $request, ?Proposal $proposal, ?WorkOrder $order): string
    {
        [$document, $status] = self::stage($request, $proposal, $order);

        return $document ? $document.' · '.$status : '—';
    }

    /** @return array{?string, string, string} Document, status and Filament color. */
    public static function stage(?CustomerRequest $request, ?Proposal $proposal, ?WorkOrder $order): array
    {
        if ($order) {
            $status = $order->operational_status;

            return ['OS', $status->getLabel(), $status->getColor()];
        }
        if ($proposal) {
            return ['Proposta', $proposal->statusLabel(), $proposal->statusColor()];
        }
        if ($request) {
            $status = $request->status->forCase();

            return ['Solicitação', $status->getLabel(), $status->getColor()];
        }

        return [null, '—', 'gray'];
    }

    public function equipmentCase(int $caseId, Asset $asset): ServiceCase
    {
        $case = $this->visible(ServiceCase::query())->where('customer_id', $asset->customer_id)
            ->with($this->relations())->findOrFail($caseId);
        $gate = Gate::forUser($this->actor);
        $gate->authorize('view', $case);
        [$request, $proposal, $order] = $this->records($case);
        [, $document] = self::equipmentSource($case, $request, $proposal, $order);
        $source = $order ?? ($request && $gate->allows('recordCustody', $request) ? $request : null);
        if (! $document && $request && ! $proposal) {
            $document = self::receiptRevision($case, $request);
        }
        abort_unless(CaseEquipment::forCase($case, $source, $document)->whereKey($asset->id)->exists(), 404);

        return $case;
    }

    public function records(ServiceCase $case): array
    {
        $order = $this->orders ? $case->workOrder : null;
        if (! $this->drafts && ! $order?->current_released_revision_id) {
            $order = null;
        }

        return [$this->requests ? $case->customerRequest : null, $this->commercial ? $case->proposal : null, $order];
    }
}
