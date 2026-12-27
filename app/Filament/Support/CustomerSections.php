<?php

namespace App\Filament\Support;

use App\Models\Asset;
use App\Models\Customer;
use Illuminate\Support\Facades\Gate;

final class CustomerSections
{
    /** @return array<string, string> */
    public static function available(Customer $customer): array
    {
        Gate::authorize('view', $customer);

        $sections = [
            'dados' => 'Dados cadastrais',
            'contatos' => 'Contatos',
            'unidades' => 'Unidades e instalações',
        ];

        if (Gate::allows('viewAny', Asset::class)) {
            $sections['equipamentos'] = 'Equipamentos e instrumentos';
        }

        if (Gate::allows('managePortal', $customer)) {
            $sections['portal'] = 'Acesso ao portal';
        }

        return $sections;
    }

    /** @param array<string, string> $available */
    public static function resolve(array $available, mixed $aba, mixed $relation): string
    {
        $section = $aba ?? match ($relation) {
            0, '0' => 'contatos',
            1, '1' => 'unidades',
            2, '2' => 'equipamentos',
            default => 'dados',
        };

        return is_string($section) && isset($available[$section]) ? $section : 'dados';
    }
}
