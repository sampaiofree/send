<?php

namespace App\Services\WorkOrders;

use App\Models\TenantSetting;
use App\Services\Tenancy\TenantContext;

final readonly class CommercialPolicy
{
    public function __construct(private TenantContext $context) {}

    public function requiresApprovedProposal(): bool
    {
        return TenantSetting::query()->first()?->requires_approved_proposal ?? $this->context->tenant()->slug === 'send';
    }
}
