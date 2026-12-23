<?php

namespace Tests\Unit;

use App\Services\Catalog\CatalogSearch;
use PHPUnit\Framework\TestCase;

class CatalogSearchTest extends TestCase
{
    public function test_equivalence_is_stronger_than_a_typo_or_shared_words(): void
    {
        $name = CatalogSearch::normalize('Calibração de Manômetro');
        foreach (['Calibracao MANOMETRO', '  manômetro - calibração', 'Calibração / de  manômetro'] as $variant) {
            $this->assertSame(100, CatalogSearch::score($name, CatalogSearch::normalize($variant)));
        }
        $this->assertSame(85, CatalogSearch::score($name, 'calibracao manomentro'));
        $this->assertSame(60, CatalogSearch::score('manometro analogico', 'manometro digital'));
        $this->assertSame(0, CatalogSearch::score('sensor', 'balanca'));
        $this->assertSame('man001', CatalogSearch::identifier('MÁN - 001'));
    }

    public function test_selector_finds_typos_and_punctuation_and_ranks_across_the_whole_list(): void
    {
        $options = array_fill(1, 100, 'Manômetro digital') + [101 => 'Manômetro', 102 => 'Sensor', 103 => 'EQP-001 · MAN-001'];
        $this->assertSame([101 => 'Manômetro', 1 => 'Manômetro digital'], CatalogSearch::options($options, 'manometro', 2));
        $this->assertSame([103 => $options[103]], CatalogSearch::options($options, 'man001'));
        $this->assertArrayHasKey(101, CatalogSearch::options($options, 'Manômentro', 110));
        $this->assertSame([], CatalogSearch::options($options, 'termopar'));
    }
}
