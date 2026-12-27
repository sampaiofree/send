<?php

namespace App\Services\Integrations;

use App\Enums\IntegrationChannel;
use App\Models\Customer;
use App\Models\Tenant;
use App\Models\TenantIntegration;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final readonly class TenantMailer
{
    public function __construct(private SmtpDelivery $delivery) {}

    public function send(Tenant $company, string $recipient, string $subject, string $view, #[\SensitiveParameter] array $data): void
    {
        [$settings, $message] = $this->message($company, $recipient, $subject);
        $this->delivery->send($settings, $message->html(view($view, $data)->render()));
    }

    public function invite(Tenant $company, Customer $customer, string $recipient, #[\SensitiveParameter] string $url): void
    {
        abort_unless($company->id === $customer->tenant_id, 403);
        $body = $company->getFilamentName()." convidou você para acessar os certificados de {$customer->legal_name}.\n\n"
            ."Entre com {$recipient}. O convite vale por 30 minutos e só pode ser usado uma vez.\n\n".$url;
        $this->sendPortal($company, $recipient, 'invitation', 'Ativar meu acesso ao portal', $body, $url);
    }

    public function resetPassword(Tenant $company, string $recipient, #[\SensitiveParameter] string $url): void
    {
        $body = 'Recebemos um pedido para redefinir sua senha no portal de '.$company->getFilamentName()
            .". Caso não tenha solicitado, ignore esta mensagem.\n\n".$url
            ."\n\nO link vale por ".config('auth.passwords.users.expire').' minutos.';
        $this->sendPortal($company, $recipient, 'reset', 'Redefinir senha do portal', $body, $url);
    }

    public function sendPortal(Tenant $company, string $recipient, string $type, string $subject, #[\SensitiveParameter] string $body, #[\SensitiveParameter] string $url): void
    {
        [$settings, $message] = $this->message($company, $recipient, $subject);
        $message = app(InstitutionalEmail::class)->compose($message, $company, $type, $body, $url);
        $this->delivery->send($settings, $message);
    }

    /** @return array{array, Email} */
    private function message(Tenant $company, string $recipient, string $subject): array
    {
        // Password recovery has an authorized portal company, but no internal membership.
        // Resolve the current credentials by that server-selected company only.
        $row = DB::table('tenant_integrations as i')
            ->join('tenants as t', 't.id', '=', 'i.tenant_id')
            ->where('t.id', $company->getKey())->where('t.status', 'active')
            ->where('i.channel', IntegrationChannel::Smtp->value)->where('i.enabled', true)
            ->whereNotNull('i.verified_at')->first(['i.configuration']);
        if (! $row || ! str_starts_with((string) config('app.url'), 'https://')) {
            throw ValidationException::withMessages(['smtp' => 'Confira o endereço HTTPS da aplicação e o SMTP em Comunicações → Integrações.']);
        }

        $integration = (new TenantIntegration)->newFromBuilder($row);
        $settings = IntegrationConfiguration::normalize(IntegrationChannel::Smtp, $integration->settings() ?? []);
        $message = (new Email)->from(new Address($settings['from_address'], $settings['from_name']))->to($recipient)->subject($subject);

        return [$settings, $message];
    }
}
