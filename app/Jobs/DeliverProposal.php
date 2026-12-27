<?php

namespace App\Jobs;

use App\Actions\Proposals\ShareProposal;
use App\Enums\DeliveryStatus as Status;
use App\Enums\IntegrationChannel;
use App\Jobs\Middleware\WithTenantContext;
use App\Models\CommunicationDelivery;
use App\Models\ProposalShareLink;
use App\Models\TenantSetting;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Integrations\CommunicationQueue;
use App\Services\Integrations\ProposalTransport;
use App\Services\Proposals\DeliveryOutcome;
use App\Services\Proposals\ProposalChannels;
use App\Services\Proposals\ProposalRecipients;
use App\Services\Proposals\SharedProposalPdf;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Throwable;

final class DeliverProposal implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 45;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $tenantId, public readonly int $actorId, public readonly int $deliveryId, public readonly ?int $actingRoleId = null)
    {
        $this->onQueue(CommunicationQueue::NAME);
    }

    public function enqueue(): void
    {
        try {
            Bus::dispatch($this);
        } catch (Throwable) {
            Log::warning('proposal.queue_unavailable', ['tenant_id' => $this->tenantId, 'delivery_id' => $this->deliveryId]);
        }
    }

    public function middleware(): array
    {
        return [new WithTenantContext($this->tenantId, $this->actorId, $this->actingRoleId ?? null)];
    }

    public function failed(?Throwable $failure): void
    {
        DeliveryOutcome::record($this->tenantId, $this->deliveryId, $this->actorId, Status::Unknown, 'interrupted');
        DeliveryOutcome::record($this->tenantId, $this->deliveryId, $this->actorId, Status::Cancelled, 'access', expected: 'pending');
    }

    public function handle(TenantContext $context, AuthorizationTransaction $transaction, ShareProposal $share, ProposalTransport $transport): void
    {
        if ($context->tenantId() !== $this->tenantId || $context->actor()->id !== $this->actorId) {
            throw new AuthorizationException;
        }
        $pending = CommunicationDelivery::where('status', 'pending')->find($this->deliveryId);
        if (! $pending || $pending->batch->membership_id !== $context->membership()->id) {
            return;
        }
        if ($pending->batch->acting_role_id !== $context->actingRoleId()) {
            throw new AuthorizationException;
        }
        $process = function () use ($context, $transaction, $share, $transport, $pending) {
            $reason = 'document';
            try {
                $source = $pending->batch->document;
                $verified = $share->eligible($context->actor(), $source->proposal_id, $source->revision_id);
                $work = $transaction->run(function () use ($context, $share, &$reason, $verified) {
                    $delivery = CommunicationDelivery::where('status', 'pending')->lockForUpdate()->find($this->deliveryId);
                    if (! $delivery) {
                        return null;
                    }
                    $document = $delivery->batch->document;
                    $revision = $share->eligible($context->actor(), $document->proposal_id, $document->revision_id, $verified);
                    if ($delivery->resent_from) {
                        Gate::forUser($context->actor())->authorize('deliveryHistory', $revision->proposal);
                    }
                    $link = ProposalShareLink::query()->findOrFail($document->link_id);
                    $url = $share->url($link, $revision);
                    if ($delivery->payload['origin'] !== SharedProposalPdf::origin()) {
                        throw new \RuntimeException;
                    }
                    $reason = 'customization';
                    if ($delivery->customized && ! TenantSetting::query()->value('allow_message_customization')) {
                        throw new \RuntimeException;
                    }
                    $reason = 'recipient';
                    $options = ProposalRecipients::options($revision)[$delivery->channel->value];
                    $group = $delivery->payload['cc'] ? $delivery->batch->deliveries()->where('channel', $delivery->channel->value)->get() : [$delivery];
                    foreach ($group as $other) {
                        $data = $other->payload;
                        if ($data['to'] !== $delivery->payload['to'] || ! $data['key']) {
                            continue;
                        }
                        if (($options[$data['key']]['name'] ?? null) !== $data['name']) {
                            throw new \RuntimeException;
                        }
                    }
                    $reason = 'channel';
                    $channel = ProposalChannels::verified($delivery->channel, $delivery->integration_version);
                    $delivery->update(['status' => Status::Processing]);
                    $delivery->attempts()->create(['sequence' => 1]);

                    return [$delivery, $channel->settings(), $url, $revision];
                });
            } catch (Throwable $failure) {
                DeliveryOutcome::record($this->tenantId, $this->deliveryId, $this->actorId, Status::Cancelled, $failure instanceof AuthorizationException ? 'access' : $reason, expected: 'pending');

                return;
            }
            if (! $work) {
                return;
            }
            try {
                $result = $transport->send(...$work);
            } catch (Throwable) {
                $result = [Status::Unknown, 'network'];
            }
            DeliveryOutcome::record($this->tenantId, $this->deliveryId, $this->actorId, ...$result);
        };
        if ($pending->channel === IntegrationChannel::Chait) {
            try {
                Cache::lock('proposal:'.$this->tenantId.':'.$pending->destination_hash, 60)->block(15, $process);
            } catch (LockTimeoutException) {
                // Leave unclaimed work available for controlled recovery.
                Log::warning('proposal.destination_busy', ['tenant_id' => $this->tenantId, 'delivery_id' => $this->deliveryId]);
            }
        } else {
            $process();
        }
    }
}
