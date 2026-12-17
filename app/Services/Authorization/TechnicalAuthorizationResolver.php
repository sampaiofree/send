<?php

namespace App\Services\Authorization;

use App\Enums\TechnicalClassification;
use App\Models\Service;
use App\Models\TechnicalAuthorization;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;

final class TechnicalAuthorizationResolver
{
    public function __construct(
        private PermissionResolver $permissions,
        private TenantContext $context,
    ) {}

    public function current(User $actor, Service $service, TechnicalClassification $classification): ?TechnicalAuthorization
    {
        $membership = $this->permissions->activeMembership($actor);

        if (! $membership || $service->tenant_id !== $membership->tenant_id
            || ! Service::query()->whereKey($service->getKey())->exists()) {
            return null;
        }

        $today = now($this->context->tenant()->timezone)->toDateString();

        return TechnicalAuthorization::query()
            ->where('tenant_user_id', $membership->id)
            ->where('service_id', $service->getKey())
            ->where('classification', $classification)
            ->where('valid_from', '<=', $today)
            ->where(fn (Builder $query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', $today))
            ->whereNull('revoked_at')
            // PV-03: additional free-text restrictions require a homologated
            // evaluation procedure. They cannot automatically authorize approval.
            ->where(fn (Builder $query) => $query->whereNull('scope_notes')->orWhere('scope_notes', ''))
            ->orderByDesc('valid_from')->orderByDesc('id')->first();
    }
}
