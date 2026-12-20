<?php

namespace App\Services\Proposals;

use App\Enums\IntegrationChannel as Channel;
use App\Models\MessageTemplate;
use App\Models\ProposalRevision;
use Illuminate\Validation\ValidationException;

final class ProposalMessage
{
    public const EVENT = 'proposal_sent';

    public const DEFAULT_VERSION = 1;

    public const LINK = '[link da proposta protegido]';

    public const SAMPLE = ['{nome}' => 'Ana', '{cliente}' => 'Oficina Exemplo', '{empresa}' => 'Laboratório Exemplo', '{numero_proposta}' => '00235/26', '{revisao}' => '01', '{validade}' => '31/12/2026', '{valor_total}' => 'R$ 150,00', '{link_proposta}' => self::LINK];

    public static function defaults(Channel $channel): array
    {
        return $channel === Channel::Smtp ? [
            'subject' => 'Proposta comercial {numero_proposta} · {empresa}',
            'body' => "Olá, {nome}!\n\nSegue a proposta comercial {numero_proposta}, revisão {revisao}, para sua análise.\n\nVisualize ou baixe o PDF até {validade} pelo link abaixo.\n{link_proposta}\n\nEstamos à disposição para esclarecer dúvidas.\n\nAtenciosamente,\n{empresa}",
        ] : ['subject' => null, 'body' => "Olá, {nome}! Aqui é a equipe da {empresa}.\n\nA proposta {numero_proposta}, revisão {revisao}, já está disponível.\nVocê pode consultar o PDF até {validade} pelo link abaixo.\n\n{link_proposta}"];
    }

    public static function current(Channel $channel): array
    {
        $row = MessageTemplate::query()->where('event', self::EVENT)->where('channel', $channel->value)->latest('version')->first();
        $text = $row?->only('subject', 'body') ?? self::defaults($channel);

        return ['text' => $text, 'version' => $row?->version ?? self::DEFAULT_VERSION, 'changed' => $row?->created_at, 'custom' => $text !== self::defaults($channel)];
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
