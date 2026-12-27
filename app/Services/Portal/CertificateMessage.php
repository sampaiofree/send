<?php

namespace App\Services\Portal;

use App\Enums\MessageEvent;
use App\Models\MessageTemplate;
use Illuminate\Validation\ValidationException;

final class CertificateMessage
{
    public const DEFAULTS = [
        'subject' => 'Certificado disponível no portal',
        'body' => "Olá, {nome}!\n\nA equipe da {empresa} disponibilizou um certificado no Portal do Cliente.\nEntre com sua conta e acesse Meus certificados.\n\n{link_portal}",
    ];

    public const SAMPLE = ['{nome}' => 'Ana', '{empresa}' => 'Laboratório Exemplo', '{link_portal}' => 'https://send.example.com/portal/exemplo'];

    public static function forDelivery(?int $version, string $name, string $company, string $url): array
    {
        $text = $version === null || $version === MessageEvent::DEFAULT_VERSION
            ? self::DEFAULTS
            : MessageTemplate::query()->where('event', MessageEvent::Certificate->value)
                ->where('channel', 'shared')->where('version', $version)->sole()->only('subject', 'body');

        return self::render($text, ['{nome}' => $name, '{empresa}' => $company, '{link_portal}' => $url]);
    }

    public static function render(array $text, array $values = self::SAMPLE): array
    {
        $errors = [];
        $message = [];
        foreach (['subject' => 255, 'body' => 4000] as $field => $limit) {
            $raw = $text[$field] ?? null;
            if (! is_string($raw) || blank($raw)) {
                $errors[$field] = 'Preencha este campo.';

                continue;
            }
            if (preg_match('/[{}<>\x00-\x08\x0b\x0c\x0e-\x1f]|@(php|include|if|foreach|eval)\b|:\/\/|www\./i', str_replace(array_keys(self::SAMPLE), '', $raw))) {
                $errors[$field] = 'Use texto simples e as variáveis indicadas. Para o endereço, use {link_portal}.';
            }
            $message[$field] = strtr($raw, $values);
            if ($field === 'subject' && (str_contains($raw, '{link_portal}') || preg_match('/[\r\n\x00]/', $message[$field]))) {
                $errors[$field] = 'Use uma única linha, sem link, no assunto.';
            }
            if ($field === 'body' && substr_count($raw, '{link_portal}') !== 1) {
                $errors[$field] = 'Inclua {link_portal} uma vez na mensagem.';
            }
            if (mb_strlen($message[$field]) > $limit) {
                $errors[$field] = "Use até $limit caracteres após preencher as variáveis.";
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $message;
    }
}
