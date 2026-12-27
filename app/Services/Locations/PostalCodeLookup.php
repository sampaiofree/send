<?php

namespace App\Services\Locations;

use App\Services\Company\LocationCatalog;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

final readonly class PostalCodeLookup
{
    public function __construct(private TenantContext $context) {}

    /** @return array{status: 'found'|'not_found'|'skipped'|'limited'|'unavailable', address: array<string, string>} */
    public function lookup(?string $postalCode): array
    {
        $tenantId = $this->context->tenantId();
        $postalCode = trim($postalCode ?? '');
        if (! preg_match('/^[0-9]{5}-?[0-9]{3}$/D', $postalCode)) {
            return ['status' => 'skipped', 'address' => []];
        }

        $digits = str_replace('-', '', $postalCode);
        $prefix = "tenants:{$tenantId}:viacep";
        $key = "{$prefix}:{$digits}";

        try {
            if (($address = Cache::get($key)) !== null) {
                return ['status' => 'found', 'address' => $address];
            }

            if (RateLimiter::hit("{$prefix}:requests", 60) > 30) {
                return ['status' => 'limited', 'address' => []];
            }

            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(1)->timeout(3)
                ->get("https://viacep.com.br/ws/{$digits}/json/");

            if (! $response->ok()) {
                return $this->unavailable('http_'.$response->status());
            }

            $data = $response->json();
            if (in_array($data['erro'] ?? null, [true, 'true'], true)) {
                return ['status' => 'not_found', 'address' => []];
            }

            $address = is_array($data) ? $this->address($data, $digits) : null;
            if ($address === null) {
                return $this->unavailable('invalid_response');
            }

            Cache::put($key, $address, now()->addDay());

            return ['status' => 'found', 'address' => $address];
        } catch (Throwable $error) {
            // Transport exceptions can include the URL with the requested postal code.
            return $this->unavailable($error::class);
        }
    }

    private function address(array $data, string $digits): ?array
    {
        $formatted = substr($digits, 0, 5).'-'.substr($digits, 5);
        if (! in_array($data['cep'] ?? null, [$digits, $formatted], true)
            || ! is_string($data['uf'] ?? null) || ! is_string($data['localidade'] ?? null)
            || strlen($data['uf']) !== 2 || mb_strlen($data['localidade']) > 120) {
            return null;
        }

        $state = LocationCatalog::stateCode($data['uf']);
        $city = LocationCatalog::cityName($state, $data['localidade']);
        if ($state === null || $city === null) {
            return null;
        }

        $address = ['country' => 'Brasil', 'state' => $state, 'city' => $city];
        foreach (['logradouro' => ['street', 255], 'bairro' => ['district', 120]] as $source => [$field, $limit]) {
            $value = $data[$source] ?? '';
            if (! is_string($value) || mb_strlen($value) > $limit || preg_match('/[<>\x00-\x1f\x7f]/', $value)) {
                return null;
            }
            if (filled($value)) {
                $address[$field] = trim($value);
            }
        }

        return $address;
    }

    private function unavailable(string $reason): array
    {
        Log::warning('Postal code lookup failed', ['tenant_id' => $this->context->tenantId(), 'reason' => $reason]);

        return ['status' => 'unavailable', 'address' => []];
    }
}
