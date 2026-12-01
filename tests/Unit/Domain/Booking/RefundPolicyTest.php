<?php

namespace App\Tests\Unit\Domain\Booking;

use App\Domain\Booking\CancellationRefused;
use App\Domain\Booking\RefundPolicy;
use App\Entity\Booking;
use App\Entity\City;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * US-22 : le remboursement dépend du délai avant MA montée.
 */
final class RefundPolicyTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function delays(): iterable
    {
        // Montée à Essaouira le 3 décembre à 10:00, 265,01 DH payés.
        yield '3 jours avant' => ['2026-11-30 10:00:00', 100, 26_501];
        yield '24 h tout juste' => ['2026-12-02 10:00:00', 100, 26_501];
        yield '24 h moins une seconde' => ['2026-12-02 10:00:01', 50, 13_250];
        yield '2 h tout juste' => ['2026-12-03 08:00:00', 50, 13_250];
        yield '2 h moins une seconde' => ['2026-12-03 08:00:01', 0, 0];
        yield 'une seconde avant' => ['2026-12-03 09:59:59', 0, 0];
    }

    #[DataProvider('delays')]
    public function testLeRemboursementSuitLeBareme(string $now, int $rate, int $amount): void
    {
        $quote = new RefundPolicy()->quote($this->booking(), new \DateTimeImmutable($now.'+00:00'));

        self::assertSame($rate, $quote->rate);
        self::assertSame($amount, $quote->amountCents);
        self::assertSame(26_501, $quote->paidCents);
    }

    public function testUneMonteePasseeNeSAnnulePlus(): void
    {
        $this->expectException(CancellationRefused::class);

        new RefundPolicy()->quote($this->booking(), new \DateTimeImmutable('2026-12-03 10:00:00+00:00'));
    }

    public function testLeDelaiSeMesureAMaMonteeMemeSiLeTrajetEstDejaParti(): void
    {
        // Le trajet a quitté Agadir à 08:00 ; je monte à Essaouira à 10:00 ; il est 08:30.
        $quote = new RefundPolicy()->quote($this->booking(), new \DateTimeImmutable('2026-12-03 08:30:00+00:00'));

        self::assertSame(0, $quote->rate);
    }

    private function booking(): Booking
    {
        $trip = new Trip($this->createStub(User::class), $this->createStub(Vehicle::class), 3, new \DateTimeImmutable('2026-12-03 08:00:00+00:00'));
        $trip->addStop($this->createStub(City::class), new \DateTimeImmutable('2026-12-03 08:00:00+00:00'));
        $from = $trip->addStop($this->createStub(City::class), new \DateTimeImmutable('2026-12-03 10:00:00+00:00'), 12_500);
        $to = $trip->addStop($this->createStub(City::class), new \DateTimeImmutable('2026-12-03 14:00:00+00:00'), 14_001);

        return new Booking('CV-AAAAAAAA', $trip, $this->createStub(User::class), $from, $to, 1, 26_501, 'key', new \DateTimeImmutable('2026-12-01'));
    }
}
