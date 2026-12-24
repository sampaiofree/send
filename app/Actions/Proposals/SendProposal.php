<?php

namespace App\Actions\Proposals;

use App\Enums\DeliveryStatus;
use App\Enums\IntegrationChannel as Channel;
use App\Jobs\DeliverProposal;
use App\Models\CommunicationBatch;
use App\Models\CommunicationDelivery;
use App\Models\Proposal;
use App\Models\ProposalRevision;
use App\Models\ProposalShareLink;
use App\Models\TenantSetting;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Proposals\ProposalChannels;
use App\Services\Proposals\ProposalMessage;
use App\Services\Proposals\ProposalRecipients;
use App\Services\Proposals\SharedProposalPdf;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class SendProposal
{
    public function __construct(private TenantContext $context, private AuthorizationTransaction $transaction, private ActivityRecorder $audit, private ShareProposal $share) {}

    public function preview(int $proposal, int $revision, array $data, ?int $previous = null): array
    {
        $document = $this->share->eligible($this->context->actor(), $proposal, $revision);

        return $this->compose($document, $data, $previous);
    }

    public function prior(Proposal $proposal, int $id): CommunicationDelivery
    {
        $gate = Gate::forUser($this->context->actor());
        $gate->authorize('share', $proposal);
        $gate->authorize('deliveryHistory', $proposal);
        $delivery = CommunicationDelivery::query()->whereHas('batch.document', fn ($q) => $q->where('proposal_id', $proposal->id))->findOrFail($id);
        if (in_array($delivery->status, [DeliveryStatus::Pending, DeliveryStatus::Processing], true)) {
            self::invalid('Aguarde a conclusão da tentativa anterior.');
        }

        return $delivery;
    }

    private function compose(ProposalRevision $revision, array $data, ?int $previous): array
    {
        if ($previous !== null && $previous < 1) {
            self::invalid('Confira a tentativa de origem.');
        }
        $prior = $previous ? $this->prior($revision->proposal, $previous) : null;
        $editable = (bool) TenantSetting::query()->value('allow_message_customization');
        $options = ProposalRecipients::options($revision);
        $rows = [];
        foreach (Channel::cases() as $channel) {
            $id = $channel->value;
            if (! $editable && (array_key_exists($id.'_body', $data) || array_key_exists($id.'_subject', $data))) {
                self::invalid('A empresa não permite personalização. Abra novamente o formulário de envio.');
            }
            if (! in_array($data[$id] ?? false, [true, '1', 1], true)) {
                continue;
            }
            $integration = ProposalChannels::verified($channel);
            $template = ProposalMessage::current($channel);
            $text = $template['text'];
            foreach (['subject', 'body'] as $field) {
                if (array_key_exists($id.'_'.$field, $data)) {
                    $text[$field] = $data[$id.'_'.$field];
                }
            }
            $recipients = ProposalRecipients::resolve($channel, $options[$id], $data, ProposalMessage::company($revision->snapshot['customer']));
            foreach ($recipients as $recipient) {
                if ($prior && ($prior->channel !== $channel || $recipient['kind'] !== 'to' || $rows)) {
                    self::invalid('Reenvie apenas a um destino pelo canal original.');
                }
                $message = ProposalMessage::render($channel, $text, ProposalMessage::variables($revision, $recipient['greeting']), $id.'_');
                $rows[] = ['channel' => $id, 'integration_version' => $integration->version, 'template_version' => $template['version'], 'customized' => $text !== $template['text'],
                    'payload' => $recipient + $message + ['origin' => SharedProposalPdf::origin()]];
            }
        }
        if (! $rows) {
            self::invalid('Selecione pelo menos um canal.');
        }
        $link = ProposalShareLink::query()->where('revision_id', $revision->id)->latest('id')->first();
        $signature = $this->digest([$this->context->membership()->id, $revision->id, $revision->content_hash, $revision->pdfFile->sha256, $previous, $editable, $rows, $link?->id, $link?->revoked_at]);

        return compact('signature', 'rows');
    }

    public function confirm(int $proposal, int $revision, array $data, string $operation, string $signature, ?int $previous = null): CommunicationBatch
    {
        $verified = CommunicationBatch::query()->where('operation', $operation)->exists()
            ? null
            : $this->share->eligible($this->context->actor(), $proposal, $revision);

        return $this->transaction->run(function () use ($proposal, $revision, $data, $operation, $signature, $previous, $verified) {
            $actor = $this->context->actor();
            $record = Proposal::query()->lockForUpdate()->findOrFail($proposal);
            Gate::forUser($actor)->authorize('share', $record);
            if ($previous) {
                Gate::forUser($actor)->authorize('deliveryHistory', $record);
            }
            if (! Str::isUuid($operation)) {
                self::invalid('Abra novamente o formulário de envio.');
            }
            $membership = $this->context->membership()->id;
            $hash = $this->digest([$membership, $proposal, $revision, $previous, $signature, $data]);
            $existing = CommunicationBatch::query()->where('operation', $operation)->first();
            if ($existing) {
                if (! hash_equals($existing->request_hash, $hash)) {
                    self::invalid('Esta solicitação já foi registrada. Abra novamente o formulário de envio.');
                }

                return $existing;
            }
            $document = $this->share->eligible($actor, $proposal, $revision, $verified);
            $preview = $this->compose($document, $data, $previous);
            if (! hash_equals($preview['signature'], $signature)) {
                self::invalid('Os dados mudaram. Atualize a prévia e confira novamente.');
            }
            $link = $this->share->obtain($actor, $document);
            $batch = CommunicationBatch::create(['acting_role_id' => $this->context->actingRoleId(), 'customer_id' => $record->customer_id, 'event' => ProposalMessage::EVENT, 'operation' => $operation, 'request_hash' => $hash, 'membership_id' => $membership]);
            $batch->document()->create($link->only('customer_id', 'proposal_id', 'revision_id', 'pdf_file_id') + ['link_id' => $link->id]);
            foreach ($preview['rows'] as $row) {
                $delivery = $batch->deliveries()->create($row + ['resent_from' => $previous, 'event_id' => (string) Str::uuid(),
                    'destination_hash' => $this->digest([$row['channel'], $row['payload']['address']])]);
                $job = new DeliverProposal($record->tenant_id, $actor->id, $delivery->id, $batch->acting_role_id);
                DB::afterCommit(fn () => $job->enqueue());
            }
            $this->audit->current($actor, $previous ? 'proposal.resent' : 'proposal.send_requested', 'communication_batch', $batch->id,
                context: ['revision_id' => $revision, 'count' => count($preview['rows']), 'previous_id' => $previous], customerId: $record->customer_id);

            return $batch;
        });
    }

    private function digest(array $data): string
    {
        return hash_hmac('sha256', json_encode([$this->context->tenantId(), $data], JSON_THROW_ON_ERROR), config('app.key'));
    }

    private static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['review' => $message]);
    }
}
