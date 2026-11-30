<?php

namespace App\Tests\Unit\Domain\Account;

use App\Domain\Account\InvalidPhoneNumber;
use App\Domain\Account\MoroccanPhone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * US-01 : le téléphone saisi à l'inscription est un mobile marocain, enregistré au format E.164.
 */
final class MoroccanPhoneTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function acceptedFormats(): iterable
    {
        yield 'national 06' => ['0612345678', '+212612345678'];
        yield 'national 07' => ['0712345678', '+212712345678'];
        yield 'avec espaces' => ['06 12 34 56 78', '+212612345678'];
        yield 'avec points' => ['06.12.34.56.78', '+212612345678'];
        yield 'avec tirets' => ['06-12-34-56-78', '+212612345678'];
        yield 'international +212' => ['+212612345678', '+212612345678'];
        yield 'international 00212' => ['00212712345678', '+212712345678'];
        yield 'international avec 0 en trop' => ['+212 0612345678', '+212612345678'];
        yield 'espaces autour' => ['  0612345678 ', '+212612345678'];
    }

    #[DataProvider('acceptedFormats')]
    public function testNormaliseUnMobileMarocainAuFormatE164(string $input, string $expected): void
    {
        self::assertTrue(MoroccanPhone::isValid($input));
        self::assertSame($expected, MoroccanPhone::normalize($input));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rejectedFormats(): iterable
    {
        yield 'vide' => [''];
        yield 'fixe 05' => ['0522123456'];
        yield 'trop court' => ['061234567'];
        yield 'trop long' => ['06123456789'];
        yield 'autre pays' => ['+33612345678'];
        yield 'lettres' => ['06abcdefgh'];
    }

    #[DataProvider('rejectedFormats')]
    public function testRefuseCeQuiNEstPasUnMobileMarocain(string $input): void
    {
        self::assertFalse(MoroccanPhone::isValid($input));

        $this->expectException(InvalidPhoneNumber::class);
        MoroccanPhone::normalize($input);
    }
}
