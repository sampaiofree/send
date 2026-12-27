<?php

namespace Tests\Unit;

use App\Services\Integrations\ProbeProcess;
use App\Services\Integrations\PublicDestination;
use App\Services\Integrations\SmtpDelivery;
use App\Services\Integrations\UnconfirmedSmtpDelivery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Mime\Email;

class SmtpDeliveryTest extends TestCase
{
    public static function responses(): array
    {
        return [
            'accepted' => ['8.8.8.8', 'success'],
            'rejected' => ['8.8.8.8', 'auth_failed'],
            'unknown' => ['8.8.8.8', 'timeout'],
            'private destination' => ['127.0.0.1', null],
        ];
    }

    #[DataProvider('responses')]
    public function test_only_verified_destination_and_confirmed_delivery_count_as_success(string $ip, ?string $result): void
    {
        $probe = $this->createMock(ProbeProcess::class);
        $probe->expects($this->exactly($result ? 2 : 1))->method('run')
            ->willReturnCallback(function ($operation, $payload) use ($ip, $result) {
                if ($operation === 'dns') {
                    $this->assertSame(['host' => 'smtp.example.test'], $payload);

                    return json_encode([$ip]);
                }
                $this->assertSame('smtp', $operation);
                $this->assertSame($ip, $payload['ip']);
                $this->assertSame('contact@example.test', $payload['recipient']);
                $this->assertStringContainsString('Subject: Teste', $payload['message']);

                return $result;
            });
        $message = (new Email)->from('tenant@example.test')->to('contact@example.test')->subject('Teste')->html('<p>Teste</p>');
        if ($result !== 'success') {
            $this->expectException($result === 'timeout' ? UnconfirmedSmtpDelivery::class : RuntimeException::class);
        }
        (new SmtpDelivery(new PublicDestination($probe), $probe))->send(['host' => 'smtp.example.test'], $message);
    }
}
