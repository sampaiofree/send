<?php

namespace Tests\Feature\Company;

use App\Models\TenantMembership;
use App\Services\Locations\PostalCodeLookup;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Authorization\AuthorizationTestCase;

final class PostalCodeLookupTest extends AuthorizationTestCase
{
    private const array RESPONSE = [
        'cep' => '01001-000', 'uf' => 'SP', 'localidade' => 'Sao Paulo',
        'logradouro' => ' Praça de Teste ', 'bairro' => 'Bairro Fictício', 'complemento' => 'lado ímpar',
        'numero' => '123', 'ibge' => '3550308',
    ];

    private PostalCodeLookup $lookup;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->activate(TenantMembership::factory()->create());
        $this->lookup = app(PostalCodeLookup::class);
    }

    public function test_only_the_cep_is_sent_and_only_normalized_address_fields_are_cached_per_tenant_for_a_day(): void
    {
        Http::fake(function (Request $request, array $options) use (&$sentOptions) {
            $sentOptions = $options;

            return Http::response(self::RESPONSE);
        });

        $result = $this->lookup->lookup('01001-000');
        $this->assertSame(['status' => 'found', 'address' => [
            'country' => 'Brasil', 'state' => 'SP', 'city' => 'São Paulo',
            'street' => 'Praça de Teste', 'district' => 'Bairro Fictício',
        ]], $result);
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->url() === 'https://viacep.com.br/ws/01001000/json/' && $request->body() === '');
        $this->assertFalse($sentOptions['allow_redirects']);
        $this->assertSame(1, $sentOptions['connect_timeout']);
        $this->assertSame(3, $sentOptions['timeout']);

        $this->travel(23)->hours();
        $this->assertSame($result, $this->lookup->lookup('01001000'));
        Http::assertSentCount(1);

        $first = app(TenantContext::class)->membership();
        $this->activate(TenantMembership::factory()->create());
        $this->assertSame($result, $this->lookup->lookup('01001000'));
        Http::assertSentCount(2);

        $this->activate($first);
        $this->travel(2)->hours();
        $this->assertSame($result, $this->lookup->lookup('01001000'));
        Http::assertSentCount(3);
        app(TenantContext::class)->clear();
        $this->assertDenied(fn () => $this->lookup->lookup('01001000'));
    }

    public function test_incomplete_and_invalid_inputs_skip_the_provider(): void
    {
        Http::fake();
        foreach ([null, '', '01001', '01-001000', '010010001', 'a01001000', '01001000?'] as $invalid) {
            $this->assertSame(['status' => 'skipped', 'address' => []], $this->lookup->lookup($invalid));
        }
        Http::assertNothingSent();
    }

    public static function unsuccessfulResponses(): array
    {
        return [
            'missing' => [['erro' => 'true'], 200, 'not_found'],
            'missing boolean' => [['erro' => true], 200, 'not_found'],
            'invalid JSON' => ['invalid JSON'],
            'another postal code' => [['cep' => '01001-001'] + self::RESPONSE],
            'city outside state' => [['uf' => 'RJ'] + self::RESPONSE],
            'unknown state' => [['uf' => 'XX'] + self::RESPONSE],
            'invalid street' => [['logradouro' => []] + self::RESPONSE],
            'long district' => [['bairro' => str_repeat('a', 121)] + self::RESPONSE],
            'markup' => [['bairro' => '<b>Test</b>'] + self::RESPONSE],
            'service error' => ['', 503],
            'redirect' => ['', 302],
        ];
    }

    #[DataProvider('unsuccessfulResponses')]
    public function test_unreliable_or_missing_responses_are_not_cached_and_a_city_only_cep_is_usable(
        array|string $body, int $httpStatus = 200, string $status = 'unavailable'
    ): void {
        Http::fakeSequence()
            ->push($body, $httpStatus)
            ->push(['logradouro' => '', 'bairro' => ''] + self::RESPONSE);

        $this->assertSame(['status' => $status, 'address' => []], $this->lookup->lookup('01001000'));
        $this->assertSame(['status' => 'found', 'address' => ['country' => 'Brasil', 'state' => 'SP', 'city' => 'São Paulo']],
            $this->lookup->lookup('01001000'));
        Http::assertSentCount(2);
    }

    public function test_connection_failures_do_not_expose_the_address_or_exception(): void
    {
        Log::spy();
        Http::fake(['*' => Http::failedConnection('Timeout for 01001000')]);

        $this->assertSame(['status' => 'unavailable', 'address' => []], $this->lookup->lookup('01001000'));
        Log::shouldHaveReceived('warning')->once()->with('Postal code lookup failed', [
            'tenant_id' => app(TenantContext::class)->tenantId(),
            'reason' => ConnectionException::class,
        ]);
    }

    public function test_thirty_external_requests_per_minute_per_tenant_and_cache_hits_do_not_consume_quota(): void
    {
        Http::fake([
            'https://viacep.com.br/ws/01001000/json/' => Http::response(self::RESPONSE),
            '*' => Http::response(['erro' => true]),
        ]);

        $this->assertSame('found', $this->lookup->lookup('01001000')['status']);
        $this->assertSame('found', $this->lookup->lookup('01001000')['status']);
        for ($i = 1; $i < 30; $i++) {
            $this->assertSame('not_found', $this->lookup->lookup('99999999')['status']);
        }
        $this->assertSame('limited', $this->lookup->lookup('99999999')['status']);
        $this->assertSame('found', $this->lookup->lookup('01001000')['status']);
        Http::assertSentCount(30);

        $first = app(TenantContext::class)->membership();
        $this->activate(TenantMembership::factory()->create());
        $this->assertSame('not_found', $this->lookup->lookup('99999999')['status']);
        $this->activate($first);
        $this->travel(61)->seconds();
        $this->assertSame('not_found', $this->lookup->lookup('99999999')['status']);
        Http::assertSentCount(32);
    }
}
