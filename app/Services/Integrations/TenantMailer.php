<?php

namespace App\Services\Integrations;

use App\Enums\IntegrationChannel;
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
        $message = (new Email)->from(new Address($settings['from_address'], $settings['from_name']))
            ->to($recipient)->subject($subject)->html(view($view, $data)->render());
        $this->delivery->send($settings, $message);
    }
}
