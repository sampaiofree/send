<?php

namespace App\Actions\Integrations;

use App\Enums\IntegrationChannel;
use App\Enums\IntegrationError;
use App\Enums\PermissionKey;
use App\Models\TenantIntegration;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Integrations\ChaitTest;
use App\Services\Integrations\IntegrationConfiguration;
use App\Services\Integrations\PublicDestination;
use App\Services\Integrations\SmtpTest;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Throwable;

final class ManageIntegrations
{
    public function __construct(
        private TenantContext $context,
        private AuthorizationTransaction $transaction,
        private ActivityRecorder $activity,
        private PublicDestination $destination,
        private SmtpTest $smtp,
        private ChaitTest $chait,
    ) {}

    private function authorize(): void
    {
        Gate::forUser($this->context->actor())->authorize(PermissionKey::CompanyManage->value);
    }

    private function current(IntegrationChannel $channel, int $version): TenantIntegration
    {
        $this->authorize();
        $record = TenantIntegration::query()->where('channel', $channel)->lockForUpdate()->first();
        if (($record?->version ?? 0) !== $version) {
            throw ValidationException::withMessages(['version' => 'A configuração mudou. Recarregue a página antes de continuar.']);
        }

        $record ??= new TenantIntegration;
        $record->channel = $channel;

        return $record;
    }

    public function save(IntegrationChannel $channel, int $version, #[\SensitiveParameter] array $input, ?bool $enabled = null): void
    {
        $this->transaction->run(function () use ($channel, $version, $input, $enabled) {
            $record = $this->current($channel, $version);
            if ($record->exists && $enabled !== null) {
                throw new AuthorizationException;
            }
            $old = $record->settings();
            $settings = IntegrationConfiguration::normalize($channel, $input, $old);
            $changed = array_keys(array_filter($settings, fn ($value, $key) => ($old[$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));
            if ($changed === []) {
                return;
            }
            if (! $record->exists) {
                $record->enabled = $enabled ?? true;
                $changed[] = 'enabled';
            }
            $record->configuration = $settings;
            $this->persist($record, $record->exists ? 'updated' : 'created', $changed);
        });
    }

    public function setEnabled(IntegrationChannel $channel, int $version, bool $enabled): void
    {
        $this->transaction->run(function () use ($channel, $version, $enabled) {
            $record = $this->current($channel, $version);
            throw_unless($record->exists, AuthorizationException::class);
            if ($enabled === $record->enabled) {
                return;
            }
            if ($enabled) {
                IntegrationConfiguration::normalize($channel, $record->settings() ?? []);
            }
            $record->enabled = $enabled;
            $this->persist($record, $enabled ? 'enabled' : 'disabled', ['enabled']);
        });
    }

    private function persist(TenantIntegration $record, string $event, array $changed): void
    {
        $record->version = ($record->version ?? 0) + 1;
        $record->last_test_at = $record->verified_at = $record->last_test_result = $record->last_error_code = null;
        $record->saveOrFail();
        $this->audit($record, $event, ['changed_fields' => $changed, 'enabled' => $record->enabled]);
    }

    private function audit(TenantIntegration $record, string $event, array $metadata): void
    {
        $this->activity->current($this->context->actor(), 'integration.'.$event, 'tenant_integration', $record->id,
            context: ['channel' => $record->channel->value, 'version' => $record->version] + $metadata);
    }

    public function test(IntegrationChannel $channel, int $version, ?string $recipient = null): ?IntegrationError
    {
        $this->authorize();
        if ($channel === IntegrationChannel::Smtp) {
            $recipient = trim($recipient ?? '', " \t");
            if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['recipient' => 'Informe um único e-mail válido para receber o teste.']);
            }
        } elseif ($recipient !== null) {
            throw ValidationException::withMessages(['recipient' => 'O teste do Chait não aceita destinatário.']);
        }

        $member = $this->context->membership()->id;
        $key = 'integration:'.$this->context->tenantId().':'.$channel->value;
        $lock = Cache::lock($key.':lock', 30);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['test' => 'Há um teste em andamento. Aguarde a conclusão.']);
        }
        $deadline = hrtime(true) / 1e9 + 20;
        try {
            $attempt = ['attempt_id' => (string) Str::uuid()];
            [$id, $settings, $company] = $this->transaction->run(function () use ($channel, $version, $attempt, $key, $lock, $deadline) {
                $record = $this->current($channel, $version);
                if (hrtime(true) / 1e9 >= $deadline || ! $lock->isOwnedByCurrentProcess()) {
                    throw ValidationException::withMessages(['test' => 'O tempo de espera terminou. Confira a configuração e tente novamente.']);
                }
                if (! $record->enabled) {
                    throw ValidationException::withMessages(['test' => 'Habilite a integração antes de testar.']);
                }
                if ($channel === IntegrationChannel::Chait && ! IntegrationConfiguration::allowedHosts()) {
                    throw ValidationException::withMessages(['test' => 'Solicite a configuração do domínio do Chait na aplicação.']);
                }

                $this->countAttempt($key.':attempts');
                $this->audit($record, 'test_started', $attempt);

                return [$record->id, $record->settings(), $this->context->tenant()->getFilamentName()];
            });

            $error = $this->connect($channel, $settings, $recipient, $company, $deadline);

            try {
                $saved = $this->transaction->run(function () use ($channel, $version, $member, $id, $attempt, $error, $lock) {
                    $this->authorize();
                    throw_unless($member === $this->context->membership()->id, AuthorizationException::class);
                    $record = TenantIntegration::query()->where('channel', $channel)->lockForUpdate()->findOrFail($id);
                    if (! $record->enabled || $record->version !== $version || ! $lock->isOwnedByCurrentProcess()) {
                        $this->audit($record, 'test_discarded', $attempt + ['code' => 'configuration_changed']);

                        return false;
                    }

                    $record->last_test_at = now('UTC');
                    $record->verified_at = $error ? null : $record->last_test_at;
                    $record->last_error_code = $error;
                    $record->last_test_result = $error ? 'failure' : 'success';
                    $record->saveOrFail();
                    $this->audit($record, 'test_completed', $attempt + ['result' => $record->last_test_result, 'code' => $error?->value]);

                    return true;
                });
            } catch (AuthorizationException $denied) {
                throw $denied;
            } catch (Throwable) {
                Log::error('integration.test_inconclusive', $attempt);
                throw ValidationException::withMessages(['test' => 'Teste inconclusivo. A tentativa pode ter sido enviada. Confira o destino antes de repetir.']);
            }
            if (! $saved) {
                throw ValidationException::withMessages(['test' => 'Resultado descartado. Confira a configuração atual e teste novamente.']);
            }

            return $error;
        } finally {
            $lock->release();
        }
    }

    // Serialized by the channel lock. A sliding window also covers minute boundaries.
    private function countAttempt(string $key): void
    {
        $now = now()->getTimestampMs();
        $recent = array_values(array_filter(Cache::get($key, []), fn ($time) => $time > $now - 60000));
        if (count($recent) >= 3) {
            $seconds = (int) ceil(($recent[0] + 60000 - $now) / 1000);
            throw ValidationException::withMessages(['test' => "Limite de testes atingido. Tente novamente em {$seconds} s."]);
        }
        $recent[] = $now;
        if (! Cache::put($key, $recent, 61)) {
            throw ValidationException::withMessages(['test' => 'Teste indisponível. Aguarde e tente novamente.']);
        }
    }

    private function connect(IntegrationChannel $channel, #[\SensitiveParameter] ?array $settings, ?string $email, string $company, float $deadline): ?IntegrationError
    {
        try {
            $settings = IntegrationConfiguration::normalize($channel, $settings ?? []);
            $host = $settings['host'] ?? parse_url($settings['webhook_url'], PHP_URL_HOST);
            $ip = $this->destination->resolve($host, $deadline);
            if (! $ip) {
                return IntegrationError::Destination;
            }

            if (hrtime(true) / 1e9 >= $deadline) {
                return IntegrationError::Timeout;
            }

            return match ($channel) {
                IntegrationChannel::Smtp => $this->smtp->send($settings, $ip, $email, $company, $deadline),
                IntegrationChannel::Chait => $this->chait->send($settings['webhook_url'], $ip, $deadline),
            };
        } catch (ValidationException) {
            return IntegrationError::Configuration;
        } catch (ProcessTimedOutException) {
            return IntegrationError::Timeout;
        } catch (Throwable) {
            return IntegrationError::Connection;
        }
    }
}
