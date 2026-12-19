<?php

namespace App\Jobs;

use App\Actions\Certificates\PublishCertificateRevision;
use App\Jobs\Middleware\WithTenantContext;
use App\Services\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

final class PublishCertificate implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 75;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $actorId,
        public readonly int $requestId,
        public readonly string $requestKey,
    ) {}

    public function middleware(): array
    {
        return [new WithTenantContext($this->tenantId, $this->actorId)];
    }

    public function handle(PublishCertificateRevision $publish, TenantContext $context): void
    {
        $publish->process($context->actor(), $this->requestId, $this->requestKey);
    }
}
