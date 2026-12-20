<?php

namespace App\Services\Integrations;

use App\Enums\DeliveryStatus as Status;
use App\Enums\IntegrationChannel;
use App\Models\CommunicationDelivery;
use App\Services\Proposals\ProposalMessage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class ProposalTransport
{
    public function __construct(private ProbeProcess $process, private PublicDestination $dns, private CommercialChait $chait) {}

    public function send(CommunicationDelivery $delivery, #[\SensitiveParameter] array $settings, #[\SensitiveParameter] string $url): array
    {
        $deadline = hrtime(true) / 1e9 + 12;
        $smtp = $delivery->channel === IntegrationChannel::Smtp;
        $host = $smtp ? $settings['host'] : parse_url($settings['webhook_url'], PHP_URL_HOST);
        $ip = $this->dns->resolve($host, $deadline);
        if (! $ip) {
            return [Status::Failed, 'destination'];
        }
        $data = $delivery->payload;
        $data['body'] = str_replace(ProposalMessage::LINK, $url, $data['body']);
        if (! $smtp) {
            return $this->chait->send($settings['webhook_url'], $ip, $delivery->event_id, $data, $deadline);
        }
        $email = (new Email)->from(new Address($settings['from_address'], $settings['from_name']))->to($data['to'])
            ->subject($data['subject'])->text($data['body']);
        if ($data['cc']) {
            $email->cc(...$data['cc']);
        }
        $result = $this->process->run('smtp', ['settings' => $settings, 'ip' => $ip, 'recipient' => $data['address'], 'message' => $email->toString(), 'commercial' => true], $deadline);

        return match ($result) {
            'success' => [Status::Accepted, null],
            'tls_failed','auth_failed','rejected' => [Status::Failed, 'rejected'],
            default => [Status::Unknown, 'network'],
        };
    }
}
