<?php

namespace Tests\Unit;

use App\Services\Company\BrazilianMasks;
use App\Services\Company\LocationCatalog;
use PHPUnit\Framework\TestCase;

class BrazilianMasksTest extends TestCase
{
    public function test_registration_formats_cover_all_states_and_preserve_alternate_lengths(): void
    {
        $masks = BrazilianMasks::registrations();
        $this->assertCount(27, $masks);
        $this->assertSame(array_keys(LocationCatalog::stateNames()), array_keys($masks));
        foreach (LocationCatalog::stateNames() as $code => $name) {
            $this->assertSame($code, LocationCatalog::stateCode(mb_strtolower($name)));
            $this->assertSame($code, LocationCatalog::stateCode(strtolower($code)));
        }
        $this->assertSame('SP', LocationCatalog::stateCode(' Sao Paulo '));
        $this->assertNull(LocationCatalog::stateCode('Outra região'));
        $lengths = [
            'AC' => [13], 'BA' => [8, 9], 'DF' => [13], 'MT' => [11], 'MG' => [13],
            'PE' => [9, 14], 'PR' => [10], 'RJ' => [8], 'RN' => [9, 10], 'RS' => [10],
            'RO' => [9, 14], 'SP' => [12, 12], 'TO' => [9, 11],
        ];
        foreach ($masks as $code => $formats) {
            $this->assertSame($lengths[$code] ?? [9], array_map(fn ($mask) => substr_count($mask, '0'), $formats), $code);
        }
    }
}
