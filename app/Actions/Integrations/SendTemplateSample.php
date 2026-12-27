<?php

namespace App\Actions\Integrations;

use App\Enums\IntegrationChannel;
use App\Enums\MessageEvent;
use App\Enums\PermissionKey;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Integrations\InstitutionalEmail;
use App\Services\Integrations\IntegrationConfiguration;
use App\Services\Integrations\IntegrationTestLimit;
use App\Services\Integrations\SmtpDelivery;
use App\Services\Proposals\ProposalChannels;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final readonly class SendTemplateSample
{
    public function __construct(
        private TenantContext $context,
        private AuthorizationTransaction $transaction,
        private ActivityRecorder $audit,
        private InstitutionalEmail $layout,
        private SmtpDelivery $smtp,
    ) {}

    public function execute(MessageEvent $event, int $version, string $attempt): void
    {
        $actor = $this->context->actor();
        Gate::forUser($actor)->authorize(PermissionKey::MessageTemplatesManage->value);
        $key = 'integration:'.$this->context->tenantId().':smtp';
        $lock = Cache::lock($key.':lock', 30);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['test' => 'Há um teste em andamento. Aguarde a conclusão.']);
        }
        try {
            [$settings, $text] = $this->transaction->run(function () use ($event, $version, $attempt, $actor, $key) {
                Gate::forUser($actor)->authorize(PermissionKey::MessageTemplatesManage->value);
                $current = $event->current();
                if ($version !== $current['version']) {
                    throw ValidationException::withMessages(['test' => 'O modelo mudou. Reabra a prévia para conferir a nova versão.']);
                }
                $integration = ProposalChannels::verified(IntegrationChannel::Smtp);
                $settings = IntegrationConfiguration::normalize(IntegrationChannel::Smtp, $integration->settings() ?? []);
                if (! Cache::add($key.':sample:'.$attempt, true, 3600)) {
                    throw ValidationException::withMessages(['test' => 'Este teste já foi solicitado. Confira sua caixa de entrada antes de repetir.']);
                }
                IntegrationTestLimit::countAttempt($key.':attempts');
                $this->audit->current($actor, 'message_template.sample_requested', 'tenant_integration', $integration->id,
                    context: ['event' => $event->value, 'version' => $version]);

                return [$settings, $current['text']];
            });

            $message = (new Email)->from(new Address($settings['from_address'], $settings['from_name']))->to(new Address($actor->email));
            $this->layout->preview($this->context->tenant(), $event, $text, $message);
            $this->smtp->send($settings, $message);
        } finally {
            $lock->release();
        }
    }
}
