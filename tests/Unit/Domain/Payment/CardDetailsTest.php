<?php

namespace App\Tests\Unit\Domain\Payment;

use App\Domain\Payment\CardDetails;
use App\Domain\Payment\InvalidCard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * US-17 : la carte est contrôlée avant tout appel à la banque, et son numéro n'est jamais exposé.
 */
final class CardDetailsTest extends TestCase
{
    private const VALID = '4242 4242 4242 4242';

    public function testUneCarteValideNeGardeQueSesQuatreDerniersChiffres(): void
    {
        $card = $this->card(self::VALID);

        self::assertSame('4242', $card->last4());
        self::assertSame(12, $card->expiryMonth);
        self::assertSame(2028, $card->expiryYear);
    }

    public function testLeNumeroNApparaitPasDansUnDump(): void
    {
        ob_start();
        var_dump($this->card('4000 0566 5566 5556'));
        $dump = (string) ob_get_clean();

        self::assertStringNotContainsString('4000056655665556', $dump);
        self::assertStringContainsString('5556', $dump);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNumbers(): iterable
    {
        yield 'Luhn faux' => ['4242 4242 4242 4241'];
        yield 'trop court' => ['4242 4242'];
        yield 'lettres' => ['4242 4242 4242 42AB'];
        yield 'vide' => [''];
    }

    #[DataProvider('invalidNumbers')]
    public function testUnNumeroInvalideEstRefuse(string $number): void
    {
        $this->expectExceptionObject(InvalidCard::number());
        $this->card($number);
    }

    public function testUneCarteQuiExpireCeMoisCiEstAcceptee(): void
    {
        self::assertSame(12, $this->card(self::VALID, '12/26')->expiryMonth);
    }

    public function testUneCarteExpireeLeMoisDernierEstRefusee(): void
    {
        $this->expectExceptionObject(InvalidCard::expired());
        $this->card(self::VALID, '11/26');
    }

    public function testUneDateMalFormeeEstRefusee(): void
    {
        $this->expectExceptionObject(InvalidCard::expiry());
        $this->card(self::VALID, '13/28');
    }

    public function testLeCvcCompteTroisChiffres(): void
    {
        $this->expectExceptionObject(InvalidCard::cvc());
        $this->card(self::VALID, cvc: '12');
    }

    private function card(string $number, string $expiry = '12/28', string $cvc = '123'): CardDetails
    {
        return CardDetails::fromInput($number, $expiry, $cvc, new \DateTimeImmutable('2026-12-01 10:00:00+00:00'));
    }
}
