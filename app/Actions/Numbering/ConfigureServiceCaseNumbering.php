<?php

namespace App\Actions\Numbering;

use App\Enums\DocumentType;
use App\Enums\PermissionKey;
use App\Models\DocumentNumber;
use App\Models\ServiceCase;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class ConfigureServiceCaseNumbering
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit) {}

    public function pending(): bool
    {
        $tenant = $this->context->tenant();

        return $tenant->setup_required_since !== null && $tenant->numbering_confirmed_at === null;
    }

    public function editable(): bool
    {
        return ServiceCase::enabled() && ! ServiceCase::query()->exists()
            && ! DB::table('service_case_counters')->where('tenant_id', $this->context->tenantId())->exists()
            && ! DocumentNumber::query()->whereIn('document_type', ['proposal', 'work_order'])->exists();
    }

    public function execute(User $actor, array $data): void
    {
        $this->transaction->run(function () use ($actor, $data) {
            Gate::forUser($actor)->authorize(PermissionKey::NumberingManage->value);
            if (! $this->editable()) {
                throw ValidationException::withMessages(['initial_counter' => 'A série de atendimentos já está em uso ou aguarda conciliação.']);
            }
            $format = SaveDocumentSequence::validateFormat([
                'document_type' => DocumentType::Proposal, 'series_key' => 'service_case', 'active' => true,
            ] + $data);
            $tenant = $this->context->tenant();
            $before = $tenant->service_case_format;
            $tenant->service_case_format = array_intersect_key($format, NumberingDefaults::SERVICE_CASE);
            $confirm = $this->pending();
            if ($confirm) {
                $tenant->numbering_confirmed_at = now();
            }
            if ($confirm || $before != $tenant->service_case_format) {
                $tenant->save();
                $this->audit->current($actor, $confirm ? 'service_case.numbering_confirmed' : 'service_case.configured', 'tenant', $tenant->id, $before, $tenant->service_case_format);
            }
        });
    }
}
