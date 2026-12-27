<?php

namespace App\Services\Proposals;

use App\Enums\IntegrationChannel as Channel;
use App\Enums\MessageEvent;
use App\Models\ProposalRevision;
use Illuminate\Validation\ValidationException;

final class ProposalMessage
{
    public const EVENT = MessageEvent::Proposal->value;

    public const LINK = '[link da proposta protegido]';

    public const SAMPLE = ['{nome}' => 'Ana', '{cliente}' => 'Oficina Exemplo', '{empresa}' => 'Laboratório Exemplo', '{numero_proposta}' => '00235/26', '{revisao}' => '01', '{validade}' => '31/12/2026', '{valor_total}' => 'R$ 150,00', '{link_proposta}' => self::LINK];

    public static function defaults(Channel $channel): array
    {
        return [
            'subject' => $channel === Channel::Smtp ? 'Proposta comercial {numero_proposta} · {empresa}' : null,
            'body' => "Olá, {nome}!\n\nSegue a proposta comercial {numero_proposta}, revisão {revisao}, para sua análise.\n\nVisualize ou baixe o PDF até {validade} pelo link abaixo.\n{link_proposta}\n\nEstamos à disposição para esclarecer dúvidas.\n\nAtenciosamente,\n{empresa}",
        ];
    }

    public static function current(Channel $channel): array
    {
        $current = MessageEvent::Proposal->current();
        if ($channel === Channel::Chait) {
            $current['text'] = ['subject' => null, 'body' => $current['legacy'] ?? $current['text']['body']];
        }
        $current['version'] = $current['legacy_versions'][$channel->value] ?? $current['version'];
        unset($current['legacy'], $current['legacy_versions']);

        return $current;
    }

    public static function variables(ProposalRevision $revision, string $name): array
    {
        $data = $revision->snapshot;

        return ['{nome}' => $name, '{cliente}' => self::company($data['customer']), '{empresa}' => self::company($data['issuer']),
            '{numero_proposta}' => $data['number'], '{revisao}' => $revision->displayNumber(), '{validade}' => $revision->valid_until->format('d/m/Y'),
            '{valor_total}' => ProposalTotals::format($data['totals']['grand_total']), '{link_proposta}' => self::LINK];
    }

    public static function company(array $data): string
    {
        return ($data['trade_name'] ?? null) ?: $data['legal_name'];
    }

    public static function render(Channel $channel, array $text, array $values = self::SAMPLE, string $prefix = ''): array
    {
        $email = $channel === Channel::Smtp;
        $errors = [];
        $out = ['subject' => null];
        if (! $email && isset($text['subject'])) {
            $errors[$prefix.'body'] = 'O WhatsApp não utiliza assunto.';
        }
        foreach ($email ? ['subject', 'body'] : ['body'] as $field) {
            $raw = $text[$field] ?? null;
            $key = $prefix.$field;
            $subject = $field === 'subject';
            if (! is_string($raw) || blank($raw)) {
                $errors[$key] = 'Preencha este campo.';

                continue;
            }
            if (preg_match('/[{}<>\x00-\x08\x0b\x0c\x0e-\x1f]|@(php|include|if|foreach|eval)\b/i', str_replace(array_keys(self::SAMPLE), '', $raw))
                || str_contains($raw, self::LINK) || preg_match('~/p/[a-f0-9]{64}~i', $raw)) {
                $errors[$key] = 'Use texto simples e somente as variáveis indicadas.';

                continue;
            }
            if (str_contains($raw, '{link_proposta}') === $subject) {
                $errors[$key] = $subject ? 'Remova o link do assunto.' : 'Inclua {link_proposta} na mensagem.';

                continue;
            }
            $out[$field] = strtr($raw, $values);
            if (substr_count($out[$field], self::LINK) !== substr_count($raw, '{link_proposta}') || preg_match('~/p/[a-f0-9]{64}~i', $out[$field])) {
                $errors[$key] = 'Confira os dados do destinatário e use somente a variável de link da proposta.';
            }
            if ($subject && preg_match('/[\r\n\x00]/', $out[$field])) {
                $errors[$key] = 'Use uma única linha no assunto.';
            }
            $max = $subject ? 255 : ($email ? 10000 : 4000);
            $url = $values === self::SAMPLE ? 'https://send.example.com' : SharedProposalPdf::origin();
            if (mb_strlen(str_replace(self::LINK, $url.'/p/'.str_repeat('x', 64), $out[$field])) > $max) {
                $errors[$key] = "Use até $max caracteres após preencher as variáveis.";
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }
}
