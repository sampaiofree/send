<?php

namespace App\Actions\Integrations;

use App\Enums\MessageEvent;
use App\Enums\PermissionKey;
use App\Models\MessageTemplate;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class SaveMessageTemplate
{
    public function __construct(private TenantContext $context, private AuthorizationTransaction $transaction, private ActivityRecorder $audit) {}

    public function execute(MessageEvent $event, int $expected, array $text): void
    {
        $this->transaction->run(function () use ($event, $expected, $text) {
            $actor = $this->context->actor();
            Gate::forUser($actor)->authorize(PermissionKey::MessageTemplatesManage->value);
            $current = $event->current();
            if ($current['version'] !== $expected) {
                throw ValidationException::withMessages(['body' => 'O modelo mudou. Reabra a edição e confira a versão atual.']);
            }
            $event->preview($text);
            $values = ['subject' => $text['subject'] ?? null, 'body' => $text['body']];
            if ($values === $current['text'] && $current['legacy'] === null) {
                return;
            }
            $row = MessageTemplate::create($values + ['event' => $event->value, 'channel' => 'shared', 'membership_id' => $this->context->membership()->id,
                'version' => $expected + 1, 'default_version' => MessageEvent::DEFAULT_VERSION]);
            $this->audit->current($actor, 'message_template.saved', 'message_template', $row->id, context: ['version' => $row->version, 'event' => $event->value]);
        });
    }
}
