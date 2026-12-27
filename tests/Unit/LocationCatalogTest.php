<?php

namespace Tests\Unit;

use App\Services\Company\LocationCatalog;
use PHPUnit\Framework\TestCase;

class LocationCatalogTest extends TestCase
{
    public function test_catalog_covers_brazil_and_keeps_identical_names_in_separate_states(): void
    {
        $states = LocationCatalog::states();
        $this->assertCount(27, $states);
        $this->assertSame('Espírito Santo (ES)', $states['ES']);
        $this->assertSame(5571, array_sum(array_map(fn ($uf) => count(LocationCatalog::cities($uf)), array_keys($states))));
        $this->assertSame('Brasília', LocationCatalog::cityName('DF', 'brasilia'));
        $this->assertSame('Fernando de Noronha', LocationCatalog::cityName('PE', 'Fernando de Noronha'));
        $this->assertSame('Boa Esperança do Norte', LocationCatalog::cityName('MT', 'Boa Esperanca do Norte'));
        $this->assertSame('Água Boa', LocationCatalog::cityName('Minas Gerais', 'agua boa'));
        $this->assertSame('Água Boa', LocationCatalog::cityName('MT', 'Água Boa'));
        $this->assertNull(LocationCatalog::cityName('SP', 'Água Boa'));
        $this->assertSame([], LocationCatalog::cities(null));
        $this->assertSame([], LocationCatalog::cities('ZZ'));
    }

    public function test_country_options_are_localized_and_support_legacy_values(): void
    {
        $this->assertSame('Brasil', array_key_first(LocationCatalog::countries()));
        $this->assertSame('Brasil', LocationCatalog::countryName('Brazil'));
        $this->assertSame('Canadá', LocationCatalog::countryName('canada'));
        $this->assertSame('Portugal', LocationCatalog::countryName('PT'));
        $this->assertNull(LocationCatalog::countryName('País desconhecido'));
    }
}
