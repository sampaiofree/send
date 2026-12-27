<?php

namespace App\Actions\Custody;

use App\Enums\AssetCustodyEventType;
use App\Models\CustodyHistory;
use App\Models\CustodyReceipt;
use App\Models\ServiceCase;
use App\Models\User;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Documents\PdfRenderer;
use App\Services\Files\PrivateFiles;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class IssueCustodyReceipt
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private TenantContext $context,
        private PdfRenderer $renderer,
        private PrivateFiles $files,
    ) {}

    public function pendingEntries(User $actor, ServiceCase $case): Builder
    {
        Gate::forUser($actor)->authorize('issueCustodyReceipt', $case);
        $source = $case->workOrder ?? $case->customerRequest;

        return $source->custodyEvents()->getQuery()
            ->where('asset_custody_history.customer_id', $case->customer_id)
            ->where('asset_custody_history.event_type', AssetCustodyEventType::Received)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('custody_receipt_entries')
                ->whereColumn('custody_receipt_entries.tenant_id', 'asset_custody_history.tenant_id')
                ->whereColumn('custody_receipt_entries.asset_custody_event_id', 'asset_custody_history.id'));
    }

    public function prepare(User $actor, int $caseId, string $key, array $entryIds): CustodyReceipt
    {
        abort_unless(Str::isUuid($key), 422);
        $entryIds = collect($entryIds)->unique()->sort()->values();
        if ($entryIds->isEmpty()) {
            throw ValidationException::withMessages(['selection' => 'Selecione pelo menos um equipamento.']);
        }

        return $this->transaction->run(function () use ($actor, $caseId, $key, $entryIds) {
            $case = ServiceCase::query()->lockForUpdate()->findOrFail($caseId);
            Gate::forUser($actor)->authorize('issueCustodyReceipt', $case);
            $existing = CustodyReceipt::query()->where('registration_key', $key)->first();
            if ($existing) {
                abort_unless($existing->service_case_id === $case->id && $existing->snapshot['entry_ids'] === $entryIds->all(), 409);

                return $existing;
            }

            $entries = $this->pendingEntries($actor, $case)->whereKey($entryIds)->orderBy('id')->get();
            if ($entries->count() !== $entryIds->count()) {
                throw ValidationException::withMessages(['selection' => 'A lista mudou. Confira os equipamentos que continuam disponíveis antes de emitir.']);
            }

            $tenant = $this->context->tenant();
            $receipt = CustodyReceipt::query()->create([
                'customer_id' => $case->customer_id,
                'service_case_id' => $case->id,
                'registration_key' => $key,
                'snapshot' => [
                    'tenant_id' => $tenant->id,
                    'company' => Arr::only($tenant->getAttributes(), ['legal_name', 'tax_id']),
                    'customer' => Arr::only($case->customer->getAttributes(), ['legal_name', 'tax_id']),
                    'case_number' => $case->display_number,
                    'timezone' => $tenant->timezone,
                    'entry_ids' => $entryIds->all(),
                    'equipment' => $entries->map(fn (CustodyHistory $entry) => Arr::only($entry->asset_snapshot, [
                        'internal_code', 'name', 'tag', 'serial_number',
                    ]))->all(),
                ],
            ]);
            foreach ($entryIds->chunk(500) as $batch) {
                DB::table('custody_receipt_entries')->insert($batch->map(fn (int $id) => [
                    'tenant_id' => $case->tenant_id,
                    'customer_id' => $case->customer_id,
                    'custody_receipt_id' => $receipt->id,
                    'asset_custody_event_id' => $id,
                ])->all());
            }

            return $receipt;
        });
    }

    public function generate(User $actor, int $caseId, int $receiptId): void
    {
        $receipt = CustodyReceipt::query()->where('service_case_id', $caseId)->findOrFail($receiptId);
        Gate::forUser($actor)->authorize('issueCustodyReceipt', $receipt->serviceCase);
        if ($receipt->stored_file_id) {
            return;
        }

        $issuedAt = now()->toImmutable();
        $bytes = $this->renderer->renderCustodyReceipt($receipt->snapshot, $issuedAt);
        $this->files->storeCustodyReceipt($actor, $receipt, $issuedAt, $bytes);
    }
}
