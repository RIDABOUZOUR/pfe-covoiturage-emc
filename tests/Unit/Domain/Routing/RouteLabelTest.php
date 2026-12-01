<?php

namespace App\Tests\Unit\Domain\Routing;

use App\Domain\Routing\RouteLabel;
use PHPUnit\Framework\TestCase;

/**
 * US-28 : distance et durée affichées au conducteur.
 */
final class RouteLabelTest extends TestCase
{
    public function testLaDistanceSAfficheEnKilometresArrondis(): void
    {
        self::assertSame("173\u{00A0}km", RouteLabel::distance(172_955));
        self::assertSame("1\u{00A0}km", RouteLabel::distance(120));
    }

    public function testLaDureeSAfficheEnHeuresEtMinutes(): void
    {
        self::assertSame("2\u{00A0}h\u{00A0}05", RouteLabel::duration(7_512));
        self::assertSame("45\u{00A0}min", RouteLabel::duration(2_700));
        self::assertSame("1\u{00A0}h\u{00A0}00", RouteLabel::duration(3_590));
    }
}
