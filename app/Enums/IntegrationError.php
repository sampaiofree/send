<?php

namespace App\Enums;

enum IntegrationError: string
{
    case Auth = 'auth_failed';
    case Tls = 'tls_failed';
    case Destination = 'destination_blocked';
    case Timeout = 'timeout';
    case Unexpected = 'test_not_confirmed';
    case Connection = 'connection_failed';
    case Webhook = 'webhook_unavailable';
    case Limit = 'rate_limited';
    case Configuration = 'invalid_configuration';

    public function guidance(): string
    {
        return match ($this) {
            self::Auth => 'Confira o usuário e a senha SMTP e tente novamente.',
            self::Tls => 'Confira o certificado, o servidor e a segurança da conexão.',
            self::Destination => 'Confira o domínio autorizado e os endereços públicos do servidor.',
            self::Timeout => 'Tempo esgotado. Confira a conexão e o resultado antes de repetir o teste.',
            self::Unexpected => 'Confira o modo Teste e o endereço do webhook no Chait.',
            self::Connection => 'Não foi possível confirmar o teste. Confira a conexão e tente novamente.',
            self::Webhook => 'Confira o endereço e a disponibilidade do webhook no Chait.',
            self::Limit => 'O Chait limitou os testes. Aguarde antes de tentar novamente.',
            self::Configuration => 'Edite a integração e informe novamente todos os dados, inclusive a credencial.',
        };
    }
}
