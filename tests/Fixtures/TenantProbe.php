<?php

namespace Tests\Fixtures;

use App\Services\Tenancy\TenantContext;
use Livewire\Component;

class TenantProbe extends Component
{
    public int $tenantId;

    public function mount(): void
    {
        $this->probe();
    }

    public function probe(): void
    {
        $this->tenantId = app(TenantContext::class)->tenantId();
    }

    public function render(): string
    {
        return '<div>{{ $tenantId }}</div>';
    }
}
