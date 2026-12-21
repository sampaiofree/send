<?php

namespace App\Actions\ServiceCases;

use App\Enums\DocumentNumberState;
use App\Enums\PermissionKey;
use App\Models\CustomerRequest;
use App\Models\DocumentNumber;
use App\Models\DocumentSequence;
use App\Models\Proposal;
use App\Models\ServiceCase;
use App\Models\StoredFile;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Authorization\PermissionResolver;
use App\Services\Numbering\NumberFormat;
use App\Services\ServiceCases\CaseRegistry;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class TransitionCases
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private PermissionResolver $permissions, private CaseRegistry $registry, private ActivityRecorder $audit) {}

    public function execute(User $actor, array $format, bool $apply = false): array
    {
        return $this->transaction->run(function () use ($actor, $format, $apply) {
            $tenant = $this->context->tenant();
            throw_unless($this->permissions->allows($actor, PermissionKey::NumberingManage)
                && (app()->runningUnitTests() || (app()->environment('local') && config('ui.preview_enabled') && str_starts_with($tenant->slug, 'ui-preview-'))), AuthorizationException::class);
            $format = Validator::make($format, [
                'prefix' => 'nullable|string|max:40|not_regex:/[\p{C}<>]/u', 'suffix' => 'nullable|string|max:40|not_regex:/[\p{C}<>]/u',
                'year_format' => 'required|in:none,yy,yyyy', 'padding' => 'required|integer|between:1,19',
                'reset_annually' => 'required|boolean', 'initial_counter' => 'required|integer|between:1,4294967295',
            ])->validate();
            if (($format['reset_annually'] && $format['year_format'] === 'none') || (ServiceCase::enabled() && $tenant->service_case_format != $format)) {
                throw ValidationException::withMessages(['sequence' => 'Confira o ano e a configuração já registrada.']);
            }
            $series = new DocumentSequence($format);
            $year = (int) now($tenant->timezone)->format('Y');
            $requests = CustomerRequest::query()->get()->keyBy('id');
            $orders = WorkOrder::query()->get()->keyBy('id');
            $numbers = DocumentNumber::query()->whereIn('document_type', ['proposal', 'work_order'])->get()->keyBy('id');
            $reserved = $numbers->filter(fn ($n) => $n->state->value === 'reserved');
            $files = StoredFile::query()->orderBy('id')->pluck('sha256', 'id');
            $report = ['tenant' => $tenant->id, 'requests' => $requests->count(), 'proposals' => Proposal::count(), 'orders' => $orders->count(), 'numbers' => $numbers->count(), 'files' => $files->count(), 'manifest' => hash('sha256', $files->toJson())];
            $groups = [];
            $errors = [];
            foreach (Proposal::query()->with(['requestLinks', 'workOrder'])->lazyById(200) as $proposal) {
                if ($proposal->requestLinks->count() > 1) {
                    $errors[] = "Origem ambígua da proposta #$proposal->id";
                }
                $request = $proposal->requestLinks->first();
                $order = $proposal->workOrder;
                if (($request && (! $requests->has($request->id) || $request->customer_id !== $proposal->customer_id))
                    || ($order && (! $orders->has($order->id) || $order->customer_id !== $proposal->customer_id))) {
                    $errors[] = "Vínculo incompatível na proposta #$proposal->id";
                }
                if ($request) {
                    $requests->forget($request->id);
                }
                if ($order) {
                    $orders->forget($order->id);
                }
                $groups[] = [$request, $proposal, $order];
            }
            foreach ($requests as $request) {
                if (in_array($request->status->value, ['converted', 'linked'])) {
                    $errors[] = "Solicitação sem vínculo #$request->id";
                }
                $groups[] = [$request, null, null];
            }
            foreach ($orders as $order) {
                if ($order->source_proposal_id) {
                    $errors[] = "OS sem proposta #$order->id";
                }
                $groups[] = [null, null, $order];
            }
            $used = [];
            $linkedNumbers = [];
            $counts = $numbers->countBy('normalized_number');
            foreach ($groups as $index => [$request,$proposal,$order]) {
                $ids = array_filter([$proposal?->document_number_id, $order?->document_number_id]);
                if ($proposal && ! $proposal->document_number_id) {
                    foreach ($reserved as $number) {
                        if ($number->document_type->value === 'proposal' && ($number->format_snapshot['proposal_id'] ?? null) === $proposal->id &&
                            preg_match('/^proposal\.'.$proposal->id.'\.issuance(?:\.after\.\d+)?$/D', $number->request_key)) {
                            $ids[] = $number->id;
                            $reserved->forget($number->id);
                        }
                    }
                }
                $references = $numbers->only($ids);
                if ($references->count() !== count($ids)) {
                    $errors[] = "Referência documental incompleta no grupo $index";
                }
                if ($references->where('state', DocumentNumberState::Reserved)->count() > 1) {
                    $errors[] = "Reservas ambíguas no grupo $index";
                }
                foreach ($references as $number) {
                    $linkedNumbers[$number->id] = true;
                    $key = $number->normalized_number;
                    if (isset($used[$key]) && $used[$key] !== $index) {
                        $errors[] = "Colisão documental #$number->id";
                    }
                    $used[$key] = $index;
                }
                $groups[$index][] = $references->pluck('normalized_number')->unique()->count() === 1 ? $references->first()->display_number : null;
            }
            foreach ($reserved as $number) {
                $errors[] = "Reserva sem vínculo #$number->id";
            }
            foreach ($numbers as $number) {
                if (! isset($linkedNumbers[$number->id]) && $counts[$number->normalized_number] > 1) {
                    $errors[] = "Número ambíguo #$number->id";
                }
                if (! ServiceCase::enabled() && NumberFormat::counterFor($series, $number->display_number, $year) >= $series->initial_counter) {
                    $errors[] = "Série alcança número #$number->id";
                }
            }
            $report += ['groups' => count($groups), 'existing' => ServiceCase::count(), 'exceptions' => $errors, 'applied' => false];
            if (! $apply || $errors) {
                return $report;
            }
            if (! ServiceCase::enabled()) {
                $tenant->service_case_format = $format;
                $tenant->save();
                $this->audit->current($actor, 'service_case.configured', 'tenant', $tenant->id, after: $format);
            }
            foreach ($groups as $group) {
                $this->registry->register(...$group);
            }
            $report['applied'] = true;

            return $report;
        });
    }
}
