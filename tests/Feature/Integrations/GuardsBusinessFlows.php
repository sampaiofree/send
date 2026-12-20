<?php

namespace Tests\Feature\Integrations;

use App\Actions\Integrations\ManageIntegrations;
use App\Enums\IntegrationChannel;
use App\Jobs\DeliverProposal;
use App\Services\Integrations\ChaitTest;
use App\Services\Integrations\ProbeProcess;
use App\Services\Integrations\ProposalTransport;
use App\Services\Integrations\SmtpTest;
use App\Services\Tenancy\TenantContext;
use Illuminate\Queue\Events\JobQueueing;
use Illuminate\Support\Facades\Event;

trait GuardsBusinessFlows
{
    // CA-INT-13: keep both channels enabled during real business transitions.
    private function enableIntegrationsWithoutOutboundCalls(): void
    {
        Event::listen(JobQueueing::class, function ($event) {
            $this->assertNotInstanceOf(DeliverProposal::class, $event->job);
        });
        $this->mock(ProposalTransport::class)->shouldNotReceive('send');
        $tenant = app(TenantContext::class)->tenantId();
        $this->beforeApplicationDestroyed(function () use ($tenant) {
            foreach (['proposal_share_links', 'communication_batches', 'communication_deliveries'] as $table) {
                $this->assertDatabaseMissing($table, ['tenant_id' => $tenant]);
            }
        });
        $this->mock(ProbeProcess::class)->shouldNotReceive('run');
        $this->mock(SmtpTest::class)->shouldNotReceive('send');
        $this->mock(ChaitTest::class)->shouldNotReceive('send');
        config(['services.chait.allowed_hosts' => ['hooks.example.com']]);
        $manage = app(ManageIntegrations::class);
        $manage->save(IntegrationChannel::Smtp, 0, [
            'host' => 'smtp.example.com', 'port' => 465, 'encryption' => 'tls',
            'username' => 'fixture', 'password' => 'fictitious',
            'from_address' => 'sender@example.com', 'from_name' => 'Teste',
        ]);
        $manage->save(IntegrationChannel::Chait, 0, [
            'webhook_url' => 'https://hooks.example.com/webhooks/'.str_repeat('a', 64),
        ], false);
        $manage->setEnabled(IntegrationChannel::Chait, 1, true);
    }
}
