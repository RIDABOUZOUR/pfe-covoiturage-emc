<?php

namespace App\Tests\Integration\Domain\Trip;

use App\Domain\Trip\EditTrip;
use App\Domain\Trip\Event\TripRescheduled;
use App\Domain\Trip\InvalidTripPlan;
use App\Domain\Trip\StopData;
use App\Domain\Trip\TripBookedMeanwhile;
use App\Domain\Trip\TripData;
use App\Domain\Trip\TripNotEditable;
use App\Domain\Trip\TripStatus;
use App\Domain\Trip\VehicleNotAvailable;
use App\Entity\City;
use App\Entity\Trip;
use App\Entity\User;
use App\Repository\TripRepository;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-11 : modifier un trajet, librement sans réservation, seulement les horaires (±30 min) après.
 */
final class EditTripTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+00:00';
    private const DEPARTURE = '2026-12-02 08:00:00+00:00';

    private User $driver;
    private City $agadir;
    private City $essaouira;
    private City $safi;
    private City $casablanca;
    private Trip $trip;

    /** @var list<TripRescheduled> */
    private array $events = [];

    protected function setUp(): void
    {
        self::bootKernel();
        static::mockTime(self::NOW);

        $this->driver = UserFactory::createOne();
        $this->agadir = CityFactory::createOne(['name' => 'Agadir']);
        $this->essaouira = CityFactory::createOne(['name' => 'Essaouira']);
        $this->safi = CityFactory::createOne(['name' => 'Safi']);
        $this->casablanca = CityFactory::createOne(['name' => 'Casablanca']);
        // Agadir 08:00 → Essaouira 10:00 → Casablanca 12:00, 100 DH le tronçon, 3 places.
        $this->trip = TripFactory::new()
            ->through([$this->agadir, $this->essaouira, $this->casablanca], new \DateTimeImmutable(self::DEPARTURE))
            ->create(['vehicle' => VehicleFactory::createOne(['owner' => $this->driver, 'seats' => 4])]);

        self::getContainer()->get(EventDispatcherInterface::class)
            ->addListener(TripRescheduled::class, function (TripRescheduled $event): void {
                $this->events[] = $event;
            });
    }

    public function testSansReservationToutEstModifiable(): void
    {
        $otherVehicle = VehicleFactory::createOne(['owner' => $this->driver, 'seats' => 4]);
        $data = new TripData();
        $data->vehicle = $otherVehicle;
        $data->seats = 4;
        $data->stops = [
            StopData::of($this->agadir, $this->at('09:00')),
            StopData::of($this->essaouira, $this->at('11:00'), 12_500),
            StopData::of($this->safi, $this->at('13:00'), 9_500),
            StopData::of($this->casablanca, $this->at('15:00'), 17_000),
        ];

        self::assertFalse($this->edit($data));

        $trip = $this->reload();
        self::assertSame('Agadir → Essaouira → Safi → Casablanca', $trip->getItinerary());
        self::assertSame($otherVehicle->getId(), $trip->getVehicle()->getId());
        self::assertSame([12_500, 9_500, 17_000], array_map(static fn ($s): int => $s->getPriceCents(), $trip->getSegments()));
        self::assertSame([4, 4, 4], array_map(static fn ($s): int => $s->getCapacity(), $trip->getSegments()));
        self::assertSame('2026-12-02 09:00', $trip->getDepartureAt()->format('Y-m-d H:i'));
        self::assertSame('2026-12-02 09:00', $trip->getOrigin()->getPlannedAt()->format('Y-m-d H:i'), 'L\'horaire annoncé suit tant qu\'il n\'y a pas de réservation.');
        self::assertSame([], $this->events, 'Aucun passager à prévenir.');
    }

    public function testSansReservationOnPeutRetirerUneEtapeEtInverserLesVilles(): void
    {
        $data = TripData::fromTrip($this->trip);
        $data->stops = [
            StopData::of($this->casablanca, $this->at('08:00')),
            StopData::of($this->agadir, $this->at('14:00'), 30_000),
        ];

        $this->edit($data);

        self::assertSame('Casablanca → Agadir', $this->reload()->getItinerary());
    }

    public function testSansReservationLeVehiculeDoitResterLUnDesSiens(): void
    {
        $data = TripData::fromTrip($this->trip);
        $data->vehicle = VehicleFactory::createOne(['seats' => 4]);

        $this->expectException(VehicleNotAvailable::class);
        $this->edit($data);
    }

    /**
     * @return iterable<string, array{\Closure(TripData, self): void}>
     */
    public static function structuralChanges(): iterable
    {
        yield 'ajouter une étape' => [static function (TripData $data, self $test): void {
            $data->stops[] = StopData::of($test->safi, $test->at('14:00'), 5_000);
        }];
        yield 'retirer une étape' => [static function (TripData $data): void {
            unset($data->stops[1]);
        }];
        yield 'changer une ville' => [static function (TripData $data, self $test): void {
            $data->stops[1]->city = $test->safi;
        }];
        yield 'réordonner' => [static function (TripData $data, self $test): void {
            $data->stops[1]->city = $test->casablanca;
            $data->stops[2]->city = $test->essaouira;
        }];
        yield 'changer un prix' => [static function (TripData $data): void {
            $data->stops[1]->priceCents = 11_000;
        }];
        yield 'changer les places' => [static function (TripData $data): void {
            $data->seats = 2;
        }];
    }

    /**
     * @param \Closure(TripData, self): void $change
     */
    #[DataProvider('structuralChanges')]
    public function testAvecReservationSeulsLesHorairesChangent(\Closure $change): void
    {
        $this->book();
        $data = TripData::fromTrip($this->trip);
        $change($data, $this);

        try {
            $this->edit($data);
            self::fail('La modification aurait dû être refusée.');
        } catch (TripBookedMeanwhile) {
        }

        self::assertSame('Agadir → Essaouira → Casablanca', $this->reload()->getItinerary());
    }

    public function testAvecReservationUnDecalageDe30MinutesEstAccepteDansLesDeuxSens(): void
    {
        $this->book();

        self::assertTrue($this->edit($this->withTimes('08:30', '09:30', '12:30')));

        $trip = $this->reload();
        self::assertSame(['08:30', '09:30', '12:30'], $this->times($trip));
        self::assertSame('2026-12-02 08:30', $trip->getDepartureAt()->format('Y-m-d H:i'));
        self::assertSame('08:00', $trip->getOrigin()->getPlannedAt()->format('H:i'), 'L\'horaire annoncé reste figé.');
    }

    public function testAvecReservationUnDecalageDe31MinutesEstRefuse(): void
    {
        $this->book();

        try {
            $this->edit($this->withTimes('08:00', '10:31', '12:00'));
            self::fail('Le décalage aurait dû être refusé.');
        } catch (InvalidTripPlan $e) {
            self::assertCount(1, $e->violations);
            self::assertSame('stops[1].at', $e->violations[0]->getPropertyPath());
            self::assertStringContainsString('Essaouira : on ne peut décaler l\'horaire que de 30 minutes au plus par rapport à l\'horaire annoncé (10:00)', (string) $e->violations[0]->getMessage());
        }

        self::assertSame(['08:00', '10:00', '12:00'], $this->times($this->reload()));
    }

    public function testLaLimiteSeMesureDepuisLHoraireAnnonceEtNonLeDernierHoraire(): void
    {
        $this->book();
        $this->edit($this->withTimes('08:20', '10:20', '12:20'));

        $this->expectException(InvalidTripPlan::class);
        $this->edit($this->withTimes('08:40', '10:40', '12:40'));
    }

    public function testUnDecalageDeclencheTripRescheduledAvecLesAnciensHoraires(): void
    {
        $this->book();

        $this->edit($this->withTimes('08:15', '10:15', '12:15'));

        self::assertCount(1, $this->events);
        self::assertSame($this->trip->getId(), $this->events[0]->trip->getId());
        self::assertSame(['08:00', '10:00', '12:00'], array_map(
            static fn (\DateTimeImmutable $at): string => $at->format('H:i'),
            $this->events[0]->previousTimes,
        ));
    }

    public function testSansChangementAucunEvenement(): void
    {
        $this->book();

        self::assertFalse($this->edit(TripData::fromTrip($this->trip)));
        self::assertSame([], $this->events);
    }

    public function testUnTrajetDejaPartiNeSeModifiePlus(): void
    {
        static::mockTime('2026-12-02 08:00:00+00:00');

        $this->expectException(TripNotEditable::class);
        $this->edit(TripData::fromTrip($this->trip));
    }

    public function testUnTrajetAnnuleNeSeModifiePlus(): void
    {
        $this->trip->setStatus(TripStatus::Cancelled);
        $this->em()->flush();

        $this->expectException(TripNotEditable::class);
        $this->edit(TripData::fromTrip($this->trip));
    }

    public function testSeulLeConducteurModifieSonTrajet(): void
    {
        $this->expectException(TripNotEditable::class);
        self::getContainer()->get(EditTrip::class)(UserFactory::createOne(), $this->trip, TripData::fromTrip($this->trip));
    }

    public function testLesReglesDePublicationSAppliquentToujours(): void
    {
        $this->book();

        try {
            // Dans la limite des 30 minutes, mais Essaouira passerait avant Agadir.
            $this->edit($this->withTimes('08:25', '09:31', '09:40'));
            self::fail('Les horaires désordonnés auraient dû être refusés.');
        } catch (InvalidTripPlan $e) {
            self::assertSame('stops[2].at', $e->violations[0]->getPropertyPath());
        }
    }

    public function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-02 '.$time.':00+00:00');
    }

    private function withTimes(string ...$times): TripData
    {
        $data = TripData::fromTrip($this->trip);
        foreach (array_values($times) as $i => $time) {
            $data->stops[$i]->at = $this->at($time);
        }

        return $data;
    }

    private function edit(TripData $data): bool
    {
        return self::getContainer()->get(EditTrip::class)($this->driver, $this->trip, $data);
    }

    /** En attendant les réservations (US-15) : une place vendue sur le premier tronçon. */
    private function book(): void
    {
        $this->em()->createQuery('UPDATE App\Entity\TripSegment s SET s.seatsBooked = 1 WHERE s.trip = :trip AND s.position = 0')
            ->setParameter('trip', $this->trip)
            ->execute();
    }

    private function reload(): Trip
    {
        $this->em()->clear();
        $trip = self::getContainer()->get(TripRepository::class)->find($this->trip->getId());
        self::assertNotNull($trip);

        return $trip;
    }

    /**
     * @return list<string>
     */
    private function times(Trip $trip): array
    {
        return array_map(static fn ($stop): string => $stop->getDepartureAt()->format('H:i'), $trip->getStops());
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
