<?php

namespace App\Tests\Integration\Repository;

use App\Domain\Booking\BookingStatus;
use App\Entity\Booking;
use App\Entity\User;
use App\Repository\BookingRepository;
use App\Tests\Factory\BookingFactory;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-21 : les réservations du passager, à venir et passées.
 */
final class PassengerBookingsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+00:00';

    private User $passenger;
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        self::bootKernel();
        static::mockTime(self::NOW);
        $this->now = new \DateTimeImmutable(self::NOW);
        $this->passenger = UserFactory::createOne();
    }

    public function testAVenirNeMontreQueMesReservationsConfirmeesDuPlusProcheAuPlusLointain(): void
    {
        $later = $this->booking(['Rabat', 'Fès'], '+3 days');
        $sooner = $this->booking(['Agadir', 'Safi'], '+1 day');
        $this->booking(['Tanger', 'Rabat'], '+2 days', BookingStatus::CancelledByDriver);
        $this->booking(['Oujda', 'Fès'], '-3 days');
        BookingFactory::createOne(['trip' => $this->trip(['Meknès', 'Kénitra'], '+1 day')]); // un autre passager

        self::assertSame(
            ['Agadir → Safi', 'Rabat → Fès'],
            $this->portions($this->repository()->findUpcomingForPassenger($this->passenger, $this->now)),
        );
        self::assertSame([$sooner->getId(), $later->getId()], array_map(
            static fn (Booking $b): ?int => $b->getId(),
            $this->repository()->findUpcomingForPassenger($this->passenger, $this->now),
        ));
    }

    public function testUneReservationEnCoursResteAVenirJusquALaDescente(): void
    {
        // Agadir 09:00 → Essaouira 11:00 → Safi 13:00 : je suis monté à Agadir, je descends à Safi.
        $trip = $this->trip(['Agadir', 'Essaouira', 'Safi'], '-1 hour');
        BookingFactory::createOne(['trip' => $trip, 'passenger' => $this->passenger, 'from' => 0, 'to' => 2]);
        BookingFactory::createOne(['trip' => $trip, 'passenger' => $this->passenger, 'from' => 0, 'to' => 1]);

        static::mockTime('2026-12-01 11:30:00+00:00');
        $now = new \DateTimeImmutable('2026-12-01 11:30:00+00:00');

        self::assertSame(['Agadir → Safi'], $this->portions($this->repository()->findUpcomingForPassenger($this->passenger, $now)));
        self::assertSame(['Agadir → Essaouira'], $this->portions($this->repository()->findHistoryForPassenger($this->passenger, $now)));
    }

    public function testLHistoriqueRegroupeLesAnnuleesEtLesPasseesDuPlusRecentAuPlusAncien(): void
    {
        $this->booking(['Tanger', 'Rabat'], '-10 days');
        $this->booking(['Oujda', 'Fès'], '+2 days', BookingStatus::CancelledByDriver);
        $this->booking(['Rabat', 'Fès'], '+5 days', BookingStatus::CancelledByPassenger);
        $this->booking(['Agadir', 'Safi'], '-2 days');
        $this->booking(['Tiznit', 'Taroudant'], '+1 day');

        self::assertSame(
            ['Rabat → Fès', 'Oujda → Fès', 'Agadir → Safi', 'Tanger → Rabat'],
            $this->portions($this->repository()->findHistoryForPassenger($this->passenger, $this->now)),
        );
        self::assertSame(4, $this->repository()->countHistoryForPassenger($this->passenger, $this->now));
    }

    public function testLHistoriqueEstPagineParDix(): void
    {
        for ($i = 1; $i <= 11; ++$i) {
            BookingFactory::createOne(['passenger' => $this->passenger, 'trip' => TripFactory::new()
                ->through([CityFactory::createOne(), CityFactory::createOne()], $this->now->modify("-$i days"))
                ->create()]);
        }

        self::assertCount(10, $this->repository()->findHistoryForPassenger($this->passenger, $this->now, 1, 10));
        self::assertCount(1, $this->repository()->findHistoryForPassenger($this->passenger, $this->now, 2, 10));
        self::assertSame(11, $this->repository()->countHistoryForPassenger($this->passenger, $this->now));
    }

    /**
     * @param list<string> $cities
     */
    private function booking(array $cities, string $offset, BookingStatus $status = BookingStatus::Confirmed): Booking
    {
        return BookingFactory::createOne(['trip' => $this->trip($cities, $offset), 'passenger' => $this->passenger, 'status' => $status]);
    }

    /**
     * @param list<string> $cities
     */
    private function trip(array $cities, string $offset): \App\Entity\Trip
    {
        return TripFactory::new()
            ->through(array_map(static fn (string $name) => CityFactory::findOrCreate(['name' => $name]), $cities), $this->now->modify($offset))
            ->create();
    }

    /**
     * @param list<Booking> $bookings
     *
     * @return list<string>
     */
    private function portions(array $bookings): array
    {
        return array_map(static fn (Booking $b): string => $b->getPortion(), $bookings);
    }

    private function repository(): BookingRepository
    {
        return self::getContainer()->get(BookingRepository::class);
    }
}
