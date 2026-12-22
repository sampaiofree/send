<?php

namespace App\Services\ServiceCases;

use App\Enums\CustomerRequestStatus;
use App\Enums\ServiceCaseStatus;
use App\Models\CustomerRequest;
use App\Models\DocumentNumber;
use App\Models\DocumentSequence;
use App\Models\Proposal;
use App\Models\ServiceCase;
use App\Models\WorkOrder;
use App\Services\Audit\ActivityRecorder;
use App\Services\Numbering\NumberFormat;
use App\Services\Numbering\SequenceCounters;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Called inside the authorized source transaction, after the tenant lock. */
final readonly class CaseRegistry
{
    public function __construct(private TenantContext $context, private ActivityRecorder $audit, private SequenceCounters $counters) {}

    public function register(?CustomerRequest $request = null, ?Proposal $proposal = null, ?WorkOrder $order = null, ?string $legacyNumber = null, ?string $key = null): ?ServiceCase
    {
        if (! ServiceCase::enabled()) {
            return null;
        }
        throw_unless(DB::transactionLevel() > 0, \LogicException::class);
        $links = array_filter(['customer_request_id' => $request?->id, 'proposal_id' => $proposal?->id, 'work_order_id' => $order?->id]);
        $source = $request ?? $proposal ?? $order;
        foreach (array_filter([$request, $proposal, $order]) as $record) {
            abort_unless($record->tenant_id === $this->context->tenantId() && $record->customer_id === $source->customer_id, 403);
        }
        if ($request && $proposal) {
            abort_unless($request->proposals()->whereKey($proposal->id)->exists(), 403);
        }
        if ($proposal && $order) {
            abort_unless($order->source_proposal_id === $proposal->id, 403);
        }
        $cases = ServiceCase::query()->where(function ($query) use ($links) {
            foreach ($links as $column => $id) {
                $query->orWhere($column, $id);
            }
        })->lockForUpdate()->get();
        if ($cases->count() > 1) {
            $this->conflict();
        }
        $case = $cases->first();
        if ($case) {
            foreach ($links as $column => $id) {
                if ($case->$column && $id !== $case->$column) {
                    $this->conflict();
                }
            }
            $case->fill($links);
            if (! $case->isDirty()) {
                return $case;
            }
            if (! $case->isOpen()) {
                $this->conflict();
            }
            $case->version++;
            $case->save();
        } else {
            $number = $legacyNumber ?? $this->allocate();
            $case = new ServiceCase($links + [
                'customer_id' => $source->customer_id, 'owner_id' => $source->created_by_membership_id,
                'display_number' => $number, 'normalized_number' => NumberFormat::normalize($number),
                'origin_key' => $key ?? array_key_first($links).':'.$source->id, 'created_at' => $source->created_at,
            ]);
            if (! $proposal && ! $order && $request?->status === CustomerRequestStatus::Cancelled) {
                $case->status = ServiceCaseStatus::Cancelled;
                $case->closure_reason = $request->cancellation_reason;
                $case->closed_at = $request->updated_at;
            }
            $case->save();
        }
        $this->audit->current($this->context->actor(), $case->wasRecentlyCreated ? 'service_case.created' : 'service_case.linked', 'service_case', $case->id, after: $links, customerId: $source->customer_id);

        return $case;
    }

    private function allocate(): string
    {
        $tenant = $this->context->tenant();
        $sequence = new DocumentSequence($tenant->service_case_format);
        $year = $this->counters->year();
        $period = NumberFormat::period($sequence, $year);
        $keys = ['tenant_id' => $tenant->id, 'period_key' => $period];
        $counter = DB::table('service_case_counters')->where($keys)->lockForUpdate()->first();
        $next = $this->counters->nextAfter($sequence, $counter?->last_allocated ?? 0);
        $display = NumberFormat::display($sequence, $next, $year);
        $normalized = NumberFormat::normalize($display);
        if (ServiceCase::query()->where('normalized_number', $normalized)->exists() ||
            DocumentNumber::query()->whereIn('document_type', ['proposal', 'work_order'])->where('normalized_number', $normalized)->exists()) {
            $this->conflict();
        }
        DB::table('service_case_counters')->updateOrInsert($keys, ['last_allocated' => $next]);

        return $display;
    }

    private function conflict(): never
    {
        throw ValidationException::withMessages(['sequence' => 'Existe um conflito de número ou vínculo. Confira a conciliação dos atendimentos.']);
    }
}
