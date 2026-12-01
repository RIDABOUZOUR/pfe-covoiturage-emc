<?php

namespace App\Tests\Integration\Domain\Trip;

use App\Domain\Booking\BookingStatus;
use App\Domain\Trip\CompleteTrips;
use App\Domain\Trip\Event\TripCompleted;
use App\Domain\Trip\TripStatus;
use App\Entity\Booking;
use App\Entity\Trip;
use App\Tests\Factory\BookingFactory;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-23 : un trajet dont la dernière étape est passée est clos, avec ses réservations confirmées ; relancer la
 * clôture ne change rien.
 */
final class CompleteTripsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+00:00';

    /** @var list<int> */
    private array $events = [];

    protected function setUp(): void
    {
        self::bootKernel();
        static::mockTime(self::NOW);
        self::getContainer()->get(EventDispatcherInterface::class)
            ->addListener(TripCompleted::class, function (TripCompleted $event): void {
                $this->events[] = (int) $event->trip->getId();
            });
    }

    public function testUnTrajetDontLaDerniereEtapeEstPasseeEstCloAvecSesReservationsConfirmees(): void
    {
        $trip = $this->trip('-1 day'); // arrivé hier à 12:00
        $first = BookingFactory::createOne(['trip' => $trip]);
        $second = BookingFactory::createOne(['trip' => $trip, 'from' => 0, 'to' => 1]);

        self::assertSame(1, $this->complete());

        self::assertSame(TripStatus::Completed, $this->reloadTrip($trip)->getStatus());
        self::assertSame(BookingStatus::Completed, $this->reloadBooking($first)->getStatus());
        self::assertSame(BookingStatus::Completed, $this->reloadBooking($second)->getStatus());
        self::assertSame([$trip->getId()], $this->events);
    }

    public function testUnTrajetEnCoursOuAVenirNEstPasTouche(): void
    {
        $running = $this->trip('-3 hours'); // parti à 07:00, arrivée à 11:00
        $upcoming = $this->trip('+1 day');
        $booking = BookingFactory::createOne(['trip' => $running]);

        self::assertSame(0, $this->complete());

        self::assertSame(TripStatus::Published, $this->reloadTrip($running)->getStatus());
        self::assertSame(TripStatus::Published, $this->reloadTrip($upcoming)->getStatus());
        self::assertSame(BookingStatus::Confirmed, $this->reloadBooking($booking)->getStatus());
        self::assertSame([], $this->events);
    }

    public function testUneArriveeALHeureExacteCompteCommePassee(): void
    {
        $trip = $this->trip('-4 hours'); // 06:00 → 08:00 → 10:00

        static::mockTime('2026-12-01 09:59:59+00:00');
        self::assertSame(0, $this->complete());

        static::mockTime(self::NOW);
        self::assertSame(1, $this->complete());
        self::assertSame(TripStatus::Completed, $this->reloadTrip($trip)->getStatus());
    }

    public function testLesReservationsAnnuleesGardentLeurStatut(): void
    {
        $trip = $this->trip('-1 day');
        $byPassenger = BookingFactory::createOne(['trip' => $trip, 'status' => BookingStatus::CancelledByPassenger]);
        $byDriver = BookingFactory::createOne(['trip' => $trip, 'status' => BookingStatus::CancelledByDriver]);

        $this->complete();

        self::assertSame(BookingStatus::CancelledByPassenger, $this->reloadBooking($byPassenger)->getStatus());
        self::assertSame(BookingStatus::CancelledByDriver, $this->reloadBooking($byDriver)->getStatus());
    }

    public function testUnTrajetAnnuleNEstJamaisClos(): void
    {
        $trip = TripFactory::new()
            ->through([CityFactory::createOne(), CityFactory::createOne()], new \DateTimeImmutable('-2 days'))
            ->create(['status' => TripStatus::Cancelled]);

        self::assertSame(0, $this->complete());
        self::assertSame(TripStatus::Cancelled, $this->reloadTrip($trip)->getStatus());
    }

    public function testRelancerLaClotureNeChangeRien(): void
    {
        $trip = $this->trip('-1 day');
        $booking = BookingFactory::createOne(['trip' => $trip]);
        $this->complete();

        static::mockTime('2026-12-02 10:00:00+00:00');
        self::assertSame(0, $this->complete());

        self::assertSame(TripStatus::Completed, $this->reloadTrip($trip)->getStatus());
        self::assertSame(BookingStatus::Completed, $this->reloadBooking($booking)->getStatus());
        self::assertSame([$trip->getId()], $this->events);
    }

    public function testPlusDUnLotDeTrajetsSontTousClos(): void
    {
        $cities = [CityFactory::createOne(), CityFactory::createOne()];
        TripFactory::new()->through($cities, new \DateTimeImmutable('2026-11-20 08:00:00+00:00'))->many(CompleteTrips::BATCH_SIZE + 5)->create();

        self::assertSame(CompleteTrips::BATCH_SIZE + 5, $this->complete());
        self::assertSame(0, (int) $this->entityManager()->getConnection()->fetchOne("SELECT COUNT(*) FROM trip WHERE status = 'published'"));
    }

    private function trip(string $offset): Trip
    {
        return TripFactory::new()
            ->through([CityFactory::createOne(), CityFactory::createOne(), CityFactory::createOne()], new \DateTimeImmutable(self::NOW)->modify($offset))
            ->create();
    }

    private function complete(): int
    {
        return self::getContainer()->get(CompleteTrips::class)();
    }

    private function reloadTrip(Trip $trip): Trip
    {
        $this->entityManager()->clear();
        $reloaded = $this->entityManager()->find(Trip::class, $trip->getId());
        self::assertNotNull($reloaded);

        return $reloaded;
    }

    private function reloadBooking(Booking $booking): Booking
    {
        $this->entityManager()->clear();
        $reloaded = $this->entityManager()->find(Booking::class, $booking->getId());
        self::assertNotNull($reloaded);

        return $reloaded;
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
