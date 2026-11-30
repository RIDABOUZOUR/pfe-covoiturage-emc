<?php

namespace App\Tests\Unit\Domain\Geography;

use App\Domain\Geography\Region;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * US-05 : la région d'une ville est choisie parmi les 12 régions du Maroc.
 */
final class RegionTest extends TestCase
{
    public function testIlYADouzeRegionsAvecChacuneUnLibelleDistinct(): void
    {
        $labels = array_map(static fn (Region $region): string => $region->label(), Region::cases());

        self::assertCount(12, $labels);
        self::assertCount(12, array_unique($labels));
    }

    public function testLeLibelleEstCeQuiSAfficheDansLesFormulaires(): void
    {
        self::assertSame('Souss-Massa', Region::SoussMassa->trans(new IdentityTranslator()));
    }
}
