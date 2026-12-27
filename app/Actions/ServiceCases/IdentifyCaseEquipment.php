<?php

namespace App\Actions\ServiceCases;

use App\Actions\Registrations\RegistrationContext;
use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\ServiceCase;
use App\Models\ServiceCaseAsset;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class IdentifyCaseEquipment
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit) {}

    public static function allowed(User $actor, ServiceCase $case, bool $adding = false): bool
    {
        $gate = Gate::forUser($actor);
        if (! $case->allowsChanges() || $gate->denies('view', $case)) {
            return false;
        }
        if ($case->work_order_id) {
            $order = $case->workOrder;

            return $order && ($gate->allows('update', $order) || $gate->allows('receive', $order) || $gate->allows('recordExecution', $order));
        }
        // Removal retains the draft-only commercial permission.
        if ($case->proposal_id && $case->proposal && $gate->allows($adding ? 'assignEquipment' : 'update', $case->proposal)) {
            return true;
        }
        $request = $case->customerRequest;

        return $request && ($gate->allows('update', $request) || $gate->allows('receive', $request));
    }

    /** @return Collection<int, ServiceCaseAsset> */
    public function execute(User $actor, ServiceCase|RegistrationContext $case, array $assetIds): Collection
    {
        return $this->transaction->run(function () use ($actor, $case, $assetIds) {
            if ($case instanceof RegistrationContext) {
                Gate::forUser($actor)->authorize('viewAny', Asset::class);
                $case = CaseEquipmentRegistration::resolve($actor, $case, lock: true);
                throw_unless($case, AuthorizationException::class);
            } else {
                $case = ServiceCase::query()->lockForUpdate()->findOrFail($case->id);
                throw_unless(self::allowed($actor, $case, adding: true), AuthorizationException::class);
            }
            $validator = Validator::make(['asset_ids' => $assetIds], [
                'asset_ids' => 'required|array|list',
                'asset_ids.*' => 'required|integer|min:1|distinct',
            ]);
            if ($validator->fails()) {
                throw ValidationException::withMessages(['asset_ids' => 'Selecione pelo menos um equipamento e remova as duplicidades.']);
            }

            $existing = ServiceCaseAsset::query()->active()->where('service_case_id', $case->id)->whereIn('asset_id', $assetIds)
                ->lockForUpdate()->get();
            $pending = array_diff($assetIds, $existing->pluck('asset_id')->all());
            if (! $pending) {
                return $existing;
            }
            $assets = Asset::query()->where('customer_id', $case->customer_id)->where('status', AssetStatus::Active)
                ->whereKey(array_values($pending))->orderBy('id')->lockForUpdate()->get(['id']);
            if ($assets->count() !== count($pending)) {
                throw ValidationException::withMessages(['asset_ids' => 'Selecione somente equipamentos ativos do cliente deste atendimento.']);
            }
            foreach ($assets as $asset) {
                $existing->push(ServiceCaseAsset::create([
                    'customer_id' => $case->customer_id,
                    'service_case_id' => $case->id,
                    'asset_id' => $asset->id,
                    'recorded_by_membership_id' => $this->context->membership()->id,
                ]));
            }
            $this->audit->current($actor, 'service_case.equipment_identified', 'service_case', $case->id,
                after: ['asset_ids' => $assets->modelKeys()], customerId: $case->customer_id);

            return $existing;
        });
    }
}
