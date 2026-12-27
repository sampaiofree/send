<?php

namespace App\Actions\Portal;

use App\Enums\DeliveryStatus;
use App\Enums\IntegrationChannel;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Integrations\TenantMailer;
use App\Services\Integrations\UnconfirmedSmtpDelivery;
use App\Services\Portal\CertificateWhatsApp;
use App\Services\Portal\PortalAccess;
use App\Services\Proposals\ProposalChannels;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final readonly class SendPortalAccess
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private TenantContext $context,
        private ActivityRecorder $audit,
        private ManageCustomerPortal $invitations,
        private TenantMailer $mailer,
        private CertificateWhatsApp $whatsApp,
    ) {}

    public function phoneOptions(User $actor, Customer $record, CustomerContact $contact): array
    {
        Gate::forUser($actor)->authorize('managePortal', $record);
        try {
            [, , , $options] = $this->destination($actor, $record, $contact, $contact->portal_version ?? 1);

            return array_map(fn ($option) => $option['label'], $options);
        } catch (ValidationException) {
            return [];
        }
    }

    /** @return array<string, array{success: bool, message: string}> */
    public function execute(User $actor, Customer $record, CustomerContact $contact, int $version, bool $email, ?string $phoneKey, bool $confirmed): array
    {
        Gate::forUser($actor)->authorize('managePortal', $record);
        if (! $email && $phoneKey === null) {
            throw ValidationException::withMessages(['email' => 'Escolha ao menos um canal de envio.']);
        }
        if ($phoneKey !== null && ! $confirmed) {
            throw ValidationException::withMessages(['chait_confirm' => 'Confirme o consentimento para o número escolhido e o modo Ativo do Chait.']);
        }
        $tenant = $this->context->tenantId();
        $limit = "portal-access:{$tenant}:{$actor->id}";
        $lock = Cache::lock("portal-access:{$tenant}:contact:{$contact->id}", 40);
        if (RateLimiter::tooManyAttempts($limit, 8) || ! $lock->get()) {
            throw ValidationException::withMessages(['recipient_email' => 'Aguarde a conclusão dos envios antes de tentar novamente.']);
        }

        try {
            $prepare = fn () => $this->transaction->run(function () use ($actor, $record, $contact, $version, $phoneKey) {
                [$customer, $current, $active, $options] = $this->destination($actor, $record, $contact, $version);
                if ($phoneKey !== null && ! isset($options[$phoneKey])) {
                    throw ValidationException::withMessages(['phone_key' => 'Confira o telefone no cadastro do contato e escolha novamente.']);
                }

                return [$customer, $current, $active, $options[$phoneKey]['address'] ?? null];
            });
            [$customer, $current, $active, $number] = $prepare();
            RateLimiter::hit($limit, 60);
            $event = (string) Str::uuid();
            $channels = array_filter(['email' => $email, 'whatsapp' => $phoneKey !== null]);
            $this->audit->current($actor, 'customer_portal.access_requested', 'customer_contact', $current->id,
                context: ['operation' => $event, 'channels' => array_keys($channels), 'whatsapp_consent_confirmed' => $phoneKey !== null],
                customerId: $customer->id);

            $results = [];
            foreach (array_keys($channels) as $channel) {
                try {
                    // SMTP may have taken several seconds. Never reuse stale permissions or numbers.
                    if ($results) {
                        [$customer, $current, $active, $number] = $prepare();
                    }
                    $status = $channel === 'email'
                        ? $this->email($actor, $customer, $current, $active)
                        : $this->message($event, $current, $number, $active);
                } catch (UnconfirmedSmtpDelivery) {
                    $status = DeliveryStatus::Unknown;
                } catch (Throwable $error) {
                    Log::warning('portal.access_failed', ['tenant_id' => $tenant, 'operation' => $event, 'channel' => $channel, 'reason' => $error::class]);
                    $status = DeliveryStatus::Failed;
                }
                $results[$channel] = $this->feedback($channel, $status, $active);
                $this->audit->current($actor, 'customer_portal.access_result', 'customer_contact', $current->id,
                    context: ['operation' => $event, 'channel' => $channel, 'status' => $status->value], customerId: $customer->id);
            }

            return $results;
        } finally {
            $lock->release();
        }
    }

    private function destination(User $actor, Customer $record, CustomerContact $contact, int $version): array
    {
        $customer = Customer::query()->findOrFail($record->id);
        Gate::forUser($actor)->authorize('managePortal', $customer);
        $current = $customer->contacts()->findOrFail($contact->id);
        $email = mb_strtolower(trim((string) $current->email));
        if (! $customer->active || ! $current->active || $current->portal_revoked_at || $current->portal_version !== $version
            || $email !== mb_strtolower(trim((string) $contact->email)) || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || $customer->contacts()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->count() !== 1) {
            throw ValidationException::withMessages(['recipient_email' => 'Confira a situação do contato e o e-mail individual antes de enviar.']);
        }
        $user = User::where('email', $email)->first();
        $link = $customer->portalUsers()->where('customer_contact_id', $current->id)->where('status', 'active')->first();
        if ($user?->disabled_at
            || ($link && (! $user || ! app(PortalAccess::class)->links($user, $this->context->tenant())->where('link.id', $link->id)->exists()))) {
            throw ValidationException::withMessages(['recipient_email' => 'Confira a conta e o vínculo deste contato no portal.']);
        }

        return [$customer, $current, $link !== null, CertificateWhatsApp::options(collect([$current->id => $current]))];
    }

    private function email(User $actor, Customer $customer, CustomerContact $contact, bool $active): DeliveryStatus
    {
        ProposalChannels::verified(IntegrationChannel::Smtp);
        if ($active) {
            $url = $this->login();
            $body = $this->loginMessage($url);
            $this->mailer->send($this->context->tenant(), trim($contact->email), 'Acesso ao Portal do Cliente', 'portal.notice', compact('url', 'body'));
        } else {
            $this->invitations->send($actor, $customer, $contact);
        }

        return DeliveryStatus::Accepted;
    }

    private function message(string $event, CustomerContact $contact, string $number, bool $active): DeliveryStatus
    {
        $integration = ProposalChannels::verified(IntegrationChannel::Chait);
        $body = $this->loginMessage($this->login());
        if (! $active) {
            $body .= "\nPara o primeiro acesso, ative sua conta pelo convite por e-mail. Se precisar, solicite o convite à empresa.";
        }

        return $this->whatsApp->sendMessage($event, $integration->version, $contact->name, $number, $body);
    }

    private function loginMessage(string $url): string
    {
        return "Use o link abaixo para entrar no Portal do Cliente.\n\n".$url;
    }

    private function login(): string
    {
        $base = preg_replace('~^http://~', 'https://', rtrim((string) config('app.url'), '/'));
        if (! str_starts_with($base, 'https://') || ! parse_url($base, PHP_URL_HOST)) {
            throw ValidationException::withMessages(['url' => 'Confira a configuração HTTPS do portal.']);
        }

        return $base.route('portal.login', ['tenant' => $this->context->tenant()->slug], false);
    }

    private function feedback(string $channel, DeliveryStatus $status, bool $active): array
    {
        $success = in_array($status, [DeliveryStatus::Accepted, DeliveryStatus::Processed], true);
        $name = $channel === 'email' ? 'E-mail' : 'WhatsApp';
        $message = match ($status) {
            DeliveryStatus::Accepted => $active ? 'E-mail de acesso aceito pelo SMTP.' : 'Convite de ativação aceito pelo serviço de e-mail.',
            DeliveryStatus::Processed => 'Aviso de WhatsApp processado pelo Chait.',
            DeliveryStatus::Unknown, DeliveryStatus::Attention => "{$name} sem confirmação. Confira o recebimento antes de repetir.",
            default => "{$name} não enviado. Confira o contato e a integração antes de tentar novamente.",
        };

        return compact('success', 'message');
    }
}
