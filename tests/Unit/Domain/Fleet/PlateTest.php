<?php

namespace App\Tests\Unit\Domain\Fleet;

use App\Domain\Fleet\InvalidPlate;
use App\Domain\Fleet\Plate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * US-07 (création, livrée avec US-03) : l'immatriculation est normalisée pour garantir son unicité.
 */
final class PlateTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function acceptedFormats(): iterable
    {
        yield 'déjà normalisée' => ['12345-A-6', '12345-A-6'];
        yield 'espaces et minuscule' => ['12345 a 6', '12345-A-6'];
        yield 'barres verticales' => ['12345|B|26', '12345-B-26'];
        yield 'lettre arabe' => ['12345-أ-6', '12345-أ-6'];
        yield 'séparateurs multiples' => ['12345 -- A  - 6', '12345-A-6'];
        yield 'immatriculation provisoire' => [' ww-123456 ', 'WW-123456'];
    }

    #[DataProvider('acceptedFormats')]
    public function testNormaliseLImmatriculation(string $input, string $expected): void
    {
        self::assertTrue(Plate::isValid($input));
        self::assertSame($expected, Plate::normalize($input));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rejectedFormats(): iterable
    {
        yield 'vide' => [''];
        yield 'trop courte' => ['1-A'];
        yield 'sans chiffre' => ['ABCD-EF'];
        yield 'caractère interdit' => ['12345-A-6!'];
        yield 'trop longue' => ['123456789-ABCDEFGHIJK'];
    }

    #[DataProvider('rejectedFormats')]
    public function testRefuseUneImmatriculationInvalide(string $input): void
    {
        self::assertFalse(Plate::isValid($input));

        $this->expectException(InvalidPlate::class);
        Plate::normalize($input);
    }
}
