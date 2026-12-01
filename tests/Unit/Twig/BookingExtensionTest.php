<?php

namespace App\Tests\Unit\Twig;

use App\Domain\Booking\BookingStatus;
use App\Entity\Booking;
use App\Entity\City;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Twig\BookingExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * US-21 : l'état d'une réservation, tel que le passager le lit.
 */
final class BookingExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{BookingStatus, string, string}>
     */
    public static function states(): iterable
    {
        yield 'confirmée, descente à venir' => [BookingStatus::Confirmed, '2026-12-02 09:59', 'Confirmée'];
        yield 'confirmée, descente passée' => [BookingStatus::Confirmed, '2026-12-02 10:00', 'Effectuée'];
        yield 'annulée par le passager' => [BookingStatus::CancelledByPassenger, '2026-12-01 10:00', 'Annulée par vous'];
        yield 'annulée par le conducteur' => [BookingStatus::CancelledByDriver, '2026-12-01 10:00', 'Annulée par le conducteur'];
        yield 'terminée' => [BookingStatus::Completed, '2026-12-01 10:00', 'Effectuée'];
    }

    #[DataProvider('states')]
    public function testLEtatEstLuDuPointDeVueDuPassager(BookingStatus $status, string $now, string $expected): void
    {
        // Montée le 2 décembre à 08:00, descente à 10:00.
        $trip = new Trip($this->createStub(User::class), $this->createStub(Vehicle::class), 3, new \DateTimeImmutable('2026-12-01'));
        $from = $trip->addStop($this->createStub(City::class), new \DateTimeImmutable('2026-12-02 08:00'));
        $to = $trip->addStop($this->createStub(City::class), new \DateTimeImmutable('2026-12-02 10:00'), 10_000);
        $booking = new Booking('CV-AAAAAAAA', $trip, $this->createStub(User::class), $from, $to, 1, 10_000, 'key', new \DateTimeImmutable('2026-12-01'));
        $booking->setStatus($status);

        self::assertSame($expected, (new BookingExtension(new MockClock($now)))->state($booking));
    }
}
