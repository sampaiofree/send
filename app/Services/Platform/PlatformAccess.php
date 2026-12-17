<?php

namespace App\Services\Platform;

use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;

final class PlatformAccess
{
    public function __construct(private TenantContext $context) {}

    public function allows(User $actor): bool
    {
        // The platform boundary must not borrow an operational context.
        try {
            $this->context->tenantId();

            return false;
        } catch (AuthorizationException) {
            return User::query()->whereKey($actor->getKey())->whereNull('disabled_at')
                ->where('is_platform_admin', true)->exists();
        }
    }
}
