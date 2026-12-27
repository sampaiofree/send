<?php

namespace App\Enums;

use App\Models\MessageTemplate;
use App\Services\Portal\CertificateMessage;
use App\Services\Proposals\ProposalMessage;

enum MessageEvent: string
{
    case Proposal = 'proposal_sent';
    case Certificate = 'certificate_available';

    public const DEFAULT_VERSION = 1;

    public function label(): string
    {
        return match ($this) {
            self::Proposal => 'Envio de proposta',
            self::Certificate => 'Certificado disponível no portal',
        };
    }

    public function defaults(): array
    {
        return match ($this) {
            self::Proposal => ProposalMessage::defaults(IntegrationChannel::Smtp),
            self::Certificate => CertificateMessage::DEFAULTS,
        };
    }

    public function sample(): array
    {
        return match ($this) {
            self::Proposal => ProposalMessage::SAMPLE,
            self::Certificate => CertificateMessage::SAMPLE,
        };
    }

    public function preview(array $text): array
    {
        if ($this === self::Certificate) {
            return CertificateMessage::render($text);
        }
        $preview = ProposalMessage::render(IntegrationChannel::Smtp, $text);
        ProposalMessage::render(IntegrationChannel::Chait, ['body' => $text['body']]);

        return $preview;
    }

    public function current(): array
    {
        $query = MessageTemplate::query()->where('event', $this->value)->latest('version');
        $row = (clone $query)->where('channel', 'shared')->first();
        $text = $row?->only('subject', 'body') ?? $this->defaults();
        $legacy = null;
        $versions = [];
        $changed = $row?->created_at;
        // Keep previously approved channel copy until the administrator reconciles it.
        if (! $row && $this === self::Proposal) {
            $email = (clone $query)->where('channel', 'smtp')->first();
            $whatsApp = (clone $query)->where('channel', 'chait')->first();
            $text = $email?->only('subject', 'body') ?? $text;
            $body = $whatsApp?->body ?? $this->defaults()['body'];
            if ($body !== $text['body']) {
                $legacy = $body;
            }
            $versions = ['smtp' => $email?->version ?? self::DEFAULT_VERSION, 'chait' => $whatsApp?->version ?? self::DEFAULT_VERSION];
            $changed = max($email?->created_at, $whatsApp?->created_at);
        }

        return ['text' => $text, 'version' => $versions ? max($versions) : ($row?->version ?? self::DEFAULT_VERSION),
            'legacy_versions' => $versions, 'changed' => $changed,
            'custom' => $legacy !== null || $text !== $this->defaults(), 'legacy' => $legacy];
    }
}
