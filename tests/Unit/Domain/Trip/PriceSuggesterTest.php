<?php

namespace App\Tests\Unit\Domain\Trip;

use App\Domain\Trip\PriceSuggester;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * US-28 : prix suggéré = km × 0,70 DH, arrondi aux 5 DH supérieurs.
 */
final class PriceSuggesterTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int}>
     */
    public static function distances(): iterable
    {
        yield 'exemple du PLAN : 173 km → 121,10 → 125 DH' => [173_000, 12_500];
        yield '100 km → 70 DH tout juste, pas d\'arrondi en plus' => [100_000, 7_000];
        yield '171,428 km → 119,9996 → 120 DH' => [171_428, 12_000];
        yield '171,429 km → 120,0003 → 125 DH' => [171_429, 12_500];
        yield '1 m → 5 DH au minimum' => [1, 500];
        yield 'distance nulle → 5 DH' => [0, 500];
        yield 'Agadir → Casablanca, 461 km → 322,70 → 325 DH' => [461_000, 32_500];
    }

    #[DataProvider('distances')]
    public function testLePrixSuggereEstArrondiAuxCinqDirhamsSuperieurs(int $distanceM, int $expectedCents): void
    {
        self::assertSame($expectedCents, new PriceSuggester()->suggestCents($distanceM));
    }
}
