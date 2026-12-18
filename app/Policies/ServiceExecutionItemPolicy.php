<?php

namespace App\Policies;

use App\Models\ServiceExecutionItem;
use App\Models\User;
use App\Services\Tenancy\TenantContext;

class ServiceExecutionItemPolicy
{
    public function __construct(private TenantContext $context) {}

    public function view(User $actor, ServiceExecutionItem $item): bool
    {
        return $item->tenant_id === $this->context->tenantId() && $item->execution && $actor->can('view', $item->execution);
    }

    public function record(User $actor, ServiceExecutionItem $item): bool
    {
        return $this->view($actor, $item) && $actor->can('record', $item->execution);
    }
}
