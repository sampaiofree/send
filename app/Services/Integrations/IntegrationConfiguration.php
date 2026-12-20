<?php

namespace App\Services\Integrations;

use App\Enums\IntegrationChannel;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class IntegrationConfiguration
{
    private const CONNECTION = ['host', 'port', 'encryption', 'username'];

    public static function allowedHosts(): array
    {
        $hosts = array_map(fn ($host) => strtolower(trim($host)), config('services.chait.allowed_hosts', []));

        return array_filter($hosts, self::validHost(...));
    }

    private static function validHost(string $host): bool
    {
        return strlen($host) <= 253 && preg_match('/\.[a-z][a-z0-9-]*$/D', $host)
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME);
    }

    public static function normalize(IntegrationChannel $channel, #[\SensitiveParameter] array $input, #[\SensitiveParameter] ?array $current = null): array
    {
        $secret = $channel->secret();
        $value = array_key_exists($secret, $input) ? $input[$secret] : '';
        unset($input[$secret]);
        $smtp = $channel === IntegrationChannel::Smtp;
        $fields = $smtp ? [...self::CONNECTION, 'from_address', 'from_name'] : [];
        if (array_diff(array_keys($input), $fields)) {
            throw ValidationException::withMessages(['configuration' => 'Dados não permitidos. Recarregue a página.']);
        }
        if (! is_string($value)) {
            throw ValidationException::withMessages([$secret => 'Informe uma credencial válida.']);
        }
        $replace = $value !== '';
        if (! $replace) {
            $value = $current[$secret] ?? '';
        }

        if (! $smtp) {
            $hosts = self::allowedHosts();
            if (! $hosts) {
                throw ValidationException::withMessages([$secret => 'Solicite a configuração do domínio do Chait na aplicação.']);
            }
            if (! preg_match('~\Ahttps://([a-zA-Z0-9.-]+)(?::443)?(/webhooks/[a-f0-9]{64})\z~', trim($value), $matches)
                || ! in_array(strtolower($matches[1]), $hosts, true)) {
                throw ValidationException::withMessages([$secret => 'Informe a URL HTTPS do webhook externo em um domínio autorizado do Chait.']);
            }

            return ['webhook_url' => 'https://'.strtolower($matches[1]).$matches[2]];
        }

        $errors = [];
        foreach ($input as $field => $raw) {
            if (is_string($raw)) {
                if (preg_match('/[\r\n\x00]/', $raw)) {
                    $errors[$field] = 'Use uma única linha.';
                }
                $input[$field] = trim($raw);
            }
        }
        $validator = Validator::make($input, [
            'host' => ['required', 'string', 'max:253'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['required', 'string', 'in:starttls,tls'],
            'username' => ['required', 'string', 'max:255'],
            'from_address' => ['required', 'string', 'email:filter', 'max:255'],
            'from_name' => ['required', 'string', 'max:255'],
        ], [], [
            'host' => 'servidor SMTP', 'port' => 'porta', 'encryption' => 'segurança da conexão',
            'username' => 'usuário SMTP', 'from_address' => 'e-mail do remetente', 'from_name' => 'nome do remetente',
        ]);
        $errors += $validator->errors()->toArray();
        if (! isset($errors['host'])) {
            $input['host'] = strtolower($input['host']);
            if (! self::validHost($input['host'])) {
                $errors['host'] = 'Informe o nome DNS completo do servidor, sem porta ou caminho.';
            }
        }
        if (! isset($errors['port'])) {
            if (! is_int($input['port']) && ! is_string($input['port'])) {
                $errors['port'] = 'Informe uma porta inteira.';
            }
            $input['port'] = (int) $input['port'];
        }
        if ($value === '' || mb_strlen($value) > 1024) {
            $errors[$secret] = 'Informe a senha SMTP com até 1.024 caracteres.';
        } elseif (! $replace) {
            foreach (self::CONNECTION as $field) {
                if (($input[$field] ?? null) !== $current[$field]) {
                    $errors[$secret] = 'Informe a senha novamente ao alterar a conexão SMTP.';
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $input + ['password' => $value];
    }
}
