<?php

namespace App\Services\Proposals;

use App\Enums\IntegrationChannel as Channel;
use App\Models\TenantIntegration;
use App\Services\Integrations\IntegrationConfiguration;
use Illuminate\Validation\ValidationException;

final class ProposalChannels
{
    public static function verified(Channel $channel, ?int $expected = null): TenantIntegration
    {
        $record = TenantIntegration::query()->where('channel', $channel->value)->first();
        $error = match (true) {
            ! $record => 'Configure a integração em Configurações → Comunicações → Integrações.',
            ! $record->enabled => 'A integração está desativada.',
            ! $record->verified_at => 'Teste a configuração vigente em Comunicações → Integrações.',
            $expected !== null && $record->version !== $expected => 'A integração mudou. Confira novamente.',
            $channel === Channel::Chait && ! config('services.chait.commercial_enabled') => 'WhatsApp comercial aguarda homologação nesta instalação.',
            default => null,
        };
        if (! $error) {
            try {
                IntegrationConfiguration::normalize($channel, $record->settings() ?? []);
            } catch (ValidationException) {
                $error = 'Revise as credenciais e o domínio autorizado em Comunicações → Integrações.';
            }
        }
        if ($error) {
            throw ValidationException::withMessages([$channel->value => $error]);
        }

        return $record;
    }
}
