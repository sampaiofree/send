<?php

namespace App\Services\Locations;

use App\Models\CustomerLocation;
use App\Models\Tenant;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ExecutionLocation
{
    public const OPTIONS = ['own_laboratory' => 'Laboratório próprio', 'customer_location' => 'Instalação do cliente', 'other' => 'Outro local'];

    public static function snapshot(?string $kind, ?CustomerLocation $location, ?string $name, Tenant $tenant, string $field): ?array
    {
        if ($kind === null) {
            return $location ? self::customer($location) : null;
        }

        return match ($kind) {
            'asset_unlocated' => null,
            'customer_location' => $location ? self::customer($location) : throw ValidationException::withMessages([$field => 'Selecione uma instalação deste cliente.']),
            'own_laboratory' => ['kind' => $kind, 'name' => $tenant->getFilamentName(), 'address' => $tenant->address],
            'other' => filled($name) ? ['kind' => $kind, 'name' => trim($name), 'address' => null] : throw ValidationException::withMessages([$field => 'Informe o local.']),
            default => throw ValidationException::withMessages([$field => 'Selecione um local válido.']),
        };
    }

    private static function customer(CustomerLocation $location): array
    {
        return $location->only('id', 'name', 'code', 'address') + [
            'kind' => 'customer_location', 'type' => $location->type->value,
            'effective_address' => $location->address ?? $location->customer->primaryLocation?->address,
        ];
    }

    public static function differs(?array $planned, array $actual): bool
    {
        if (! $planned || blank($planned['name'] ?? null)) {
            return false;
        }
        $plannedKind = $planned['kind'] ?? (isset($planned['id']) ? 'customer_location' : null);
        $actualKind = $actual['kind'] ?? (isset($actual['id']) ? 'customer_location' : null);
        if ($plannedKind !== $actualKind) {
            return true;
        }

        return match ($plannedKind) {
            'customer_location' => (int) ($planned['id'] ?? 0) !== (int) ($actual['id'] ?? 0),
            'own_laboratory' => false,
            default => Str::lower(Str::squish($planned['name'])) !== Str::lower(Str::squish($actual['name'] ?? '')),
        };
    }
}
