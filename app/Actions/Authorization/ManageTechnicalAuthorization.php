<?php

namespace App\Actions\Authorization;

use App\Enums\TechnicalClassification;
use App\Models\Service;
use App\Models\TechnicalAuthorization;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final class ManageTechnicalAuthorization
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private TenantContext $context,
    ) {}

    public function grant(
        User $actor,
        TenantMembership $target,
        Service $service,
        TechnicalClassification $classification,
        string $validFrom,
        ?string $validUntil = null,
        ?string $scopeNotes = null,
    ): TechnicalAuthorization {
        return $this->transaction->run(function () use ($actor, $target, $service, $classification, $validFrom, $validUntil, $scopeNotes) {
            $target = TenantMembership::query()->where('tenant_id', $this->context->tenantId())->findOrFail($target->id);
            $service = Service::query()->findOrFail($service->getKey());
            Gate::forUser($actor)->authorize('grant', [TechnicalAuthorization::class, $target, $service]);

            $dates = Validator::make(['valid_from' => $validFrom, 'valid_until' => $validUntil, 'scope_notes' => $scopeNotes], [
                'valid_from' => ['required', 'date_format:Y-m-d'],
                'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
                'scope_notes' => ['nullable', 'string', 'max:10000'],
            ])->validate();

            $authorization = new TechnicalAuthorization($dates + ['classification' => $classification]);
            $authorization->membership()->associate($target);
            $authorization->service()->associate($service);
            $authorization->grantedBy()->associate($this->context->membership());
            $authorization->save();

            return $authorization;
        });
    }

    public function revoke(User $actor, TechnicalAuthorization $authorization): void
    {
        $this->transaction->run(function () use ($actor, $authorization) {
            $authorization = TechnicalAuthorization::query()->findOrFail($authorization->id);
            Gate::forUser($actor)->authorize('revoke', $authorization);

            if ($authorization->revoked_at === null) {
                $authorization->revoked_at = now();
                $authorization->save();
            }
        });
    }
}
