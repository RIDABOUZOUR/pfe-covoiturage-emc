<?php

namespace App\Tests\Unit\Domain\Money;

use App\Domain\Money\Dh;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * US-09 / PLAN.md : montants en dirhams avec deux décimales, par exemple « 120,00 DH ».
 */
final class DhTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string}>
     */
    public static function amounts(): iterable
    {
        yield 'dirhams ronds' => [12_000, "120,00\u{00A0}DH"];
        yield 'centimes' => [26_550, "265,50\u{00A0}DH"];
        yield 'milliers' => [125_050, "1\u{202F}250,50\u{00A0}DH"];
        yield 'moins d\'un dirham' => [5, "0,05\u{00A0}DH"];
        yield 'zéro' => [0, "0,00\u{00A0}DH"];
        yield 'négatif' => [-1_000, "-10,00\u{00A0}DH"];
    }

    #[DataProvider('amounts')]
    public function testUnMontantEnCentimesSAfficheEnDirhams(int $cents, string $expected): void
    {
        self::assertSame($expected, Dh::format($cents));
    }
}
