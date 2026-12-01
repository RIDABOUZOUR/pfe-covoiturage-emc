<?php

namespace App\Tests\Unit\Domain\Routing;

use App\Domain\Geography\GeoPoint;
use App\Domain\Routing\DistanceEstimator;
use PHPUnit\Framework\TestCase;

/**
 * US-30 : sans itinéraire routier, la distance est estimée à vol d'oiseau × 1,3.
 */
final class DistanceEstimatorTest extends TestCase
{
    public function testLaDistanceAVolDOiseauSuitLaFormuleDeHaversine(): void
    {
        $crowFlies = new DistanceEstimator()->crowFliesM(self::agadir(), self::essaouira());

        self::assertEqualsWithDelta(121_150, $crowFlies, 50, 'Agadir → Essaouira : environ 121 km à vol d\'oiseau.');
    }

    public function testLEstimationMultiplieParUnVirguleTroisEtArrondit(): void
    {
        $leg = new DistanceEstimator()->estimate(self::agadir(), self::essaouira());

        self::assertSame(157_495, $leg->distanceM);
        self::assertTrue($leg->estimated);
        self::assertNull($leg->durationS, 'Pas de durée sur une distance estimée.');
        self::assertSame([], $leg->geometry, 'Pas de tracé sur une distance estimée.');
    }

    public function testUnMemePointDonneZero(): void
    {
        self::assertSame(0, new DistanceEstimator()->estimateM(self::agadir(), self::agadir()));
    }

    private static function agadir(): GeoPoint
    {
        return new GeoPoint('30.427800', '-9.598100', 'Agadir');
    }

    private static function essaouira(): GeoPoint
    {
        return new GeoPoint('31.508500', '-9.759500', 'Essaouira');
    }
}
