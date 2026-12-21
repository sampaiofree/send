<?php

namespace App\Jobs;

use App\Actions\Documents\GenerateDemoPdf;
use App\Jobs\Middleware\WithTenantContext;
use App\Services\Documents\DemoDocument;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

final class RenderDemoPdf implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 75;

    public array $backoff = [5, 15];

    public readonly string $requestId;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $actorId,
        public readonly DemoDocument $document,
        ?string $requestId = null,
        public readonly ?int $actingRoleId = null,
    ) {
        $this->requestId = $requestId ?? (string) Str::uuid();
    }

    public function middleware(): array
    {
        return [new WithTenantContext($this->tenantId, $this->actorId, $this->actingRoleId ?? null)];
    }

    public function handle(GenerateDemoPdf $generate, TenantContext $context): void
    {
        throw_unless($context->tenantId() === $this->tenantId && $context->actor()->id === $this->actorId, AuthorizationException::class);
        $generate->execute($context->actor(), $this->requestId, $this->document);
    }
}
