<?php

namespace App\Actions\Proposals;

use App\Enums\IntegrationChannel;
use App\Enums\PermissionKey;
use App\Models\MessageTemplate;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Proposals\ProposalMessage;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class SaveMessageTemplate
{
    public function __construct(private TenantContext $context, private AuthorizationTransaction $transaction, private ActivityRecorder $audit) {}

    public function execute(IntegrationChannel $channel, int $expected, array $text): void
    {
        $this->transaction->run(function () use ($channel, $expected, $text) {
            $actor = $this->context->actor();
            Gate::forUser($actor)->authorize(PermissionKey::MessageTemplatesManage->value);
            $current = ProposalMessage::current($channel);
            if ($current['version'] !== $expected) {
                throw ValidationException::withMessages(['body' => 'O modelo mudou. Reabra a edição e confira a versão atual.']);
            }
            ProposalMessage::render($channel, $text);
            $values = ['subject' => $text['subject'] ?? null, 'body' => $text['body']];
            if ($values === $current['text']) {
                return;
            }
            $row = MessageTemplate::create($values + ['event' => ProposalMessage::EVENT, 'channel' => $channel->value, 'membership_id' => $this->context->membership()->id,
                'version' => $expected + 1, 'default_version' => ProposalMessage::DEFAULT_VERSION]);
            $this->audit->current($actor, 'message_template.saved', 'message_template', $row->id, context: ['version' => $row->version, 'channel' => $channel->value]);
        });
    }
}
