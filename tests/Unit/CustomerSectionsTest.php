<?php

namespace Tests\Unit;

use App\Filament\Resources\CustomerResource;
use App\Filament\Support\CustomerSections;
use PHPUnit\Framework\TestCase;

final class CustomerSectionsTest extends TestCase
{
    public function test_legacy_links_and_explicit_sections_obey_the_same_access_list(): void
    {
        $available = ['dados' => 'Dados', 'contatos' => 'Contatos', 'unidades' => 'Unidades'];

        self::assertSame('dados', CustomerSections::resolve($available, null, null));
        self::assertSame('contatos', CustomerSections::resolve($available, null, '0'));
        self::assertSame('unidades', CustomerSections::resolve($available, null, '1'));
        self::assertSame('dados', CustomerSections::resolve($available, null, '2'));
        self::assertSame('dados', CustomerSections::resolve($available, 'equipamentos', '1'));
        self::assertSame('dados', CustomerSections::resolve($available, ['portal'], '0'));
        self::assertSame('dados', CustomerSections::resolve($available, null, ['0']));
        self::assertSame('contatos', CustomerSections::resolve($available, 'contatos', '1'));

        $available['equipamentos'] = 'Equipamentos';
        self::assertSame('equipamentos', CustomerSections::resolve($available, null, '2'));
    }

    public function test_list_return_keeps_zero_and_discards_foreign_parameters(): void
    {
        $params = [
            'search' => '0',
            'filters' => ['person_type' => ['value' => 'company'], 'active' => ['value' => '0']],
            'sort' => 'legal_name:desc',
            'page' => 2,
        ];

        self::assertSame($params, CustomerResource::listParameters($params + ['tenant' => 'other', 'return' => '//example.org']));
        self::assertSame([], CustomerResource::listParameters([
            'filters' => ['person_type' => ['value' => 'unknown'], 'active' => ['value' => '2']],
            'search' => ['invalid'],
            'sort' => 'tenant_id:asc',
            'page' => -1,
        ]));
    }
}
