<?php

namespace App\Tests\Unit\Domain\Payment;

use App\Domain\Payment\CardDetails;
use App\Domain\Payment\FakePaymentGateway;
use App\Domain\Payment\PaymentDeclined;
use App\Entity\Payment;
use PHPUnit\Framework\TestCase;

/**
 * US-17 : paiement simulé, une carte se terminant par 0002 est refusée.
 */
final class FakePaymentGatewayTest extends TestCase
{
    public function testUneCarteSeTerminantPar0002EstRefusee(): void
    {
        $this->expectException(PaymentDeclined::class);
        (new FakePaymentGateway())->charge(26_500, $this->card('4000 0000 0000 0002'));
    }

    public function testLesAutresCartesSontAccepteesAvecUneReferenceUnique(): void
    {
        $gateway = new FakePaymentGateway();

        $first = $gateway->charge(26_500, $this->card('4242 4242 4242 4242'));
        $second = $gateway->charge(26_500, $this->card('4242 4242 4242 4242'));

        self::assertMatchesRegularExpression('/^SIM-[0-9A-F]{12}$/', $first);
        self::assertNotSame($first, $second);
    }

    public function testUnRemboursementEstToujoursAccepte(): void
    {
        self::assertStringStartsWith('SIM-', (new FakePaymentGateway())->refund($this->createStub(Payment::class), 26_500));
    }

    private function card(string $number): CardDetails
    {
        return CardDetails::fromInput($number, '12/28', '123', new \DateTimeImmutable('2026-12-01'));
    }
}
