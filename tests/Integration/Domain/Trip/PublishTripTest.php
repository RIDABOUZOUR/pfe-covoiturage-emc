<?php

namespace App\Tests\Integration\Domain\Trip;

use App\Domain\Trip\InvalidTripPlan;
use App\Domain\Trip\PublishTrip;
use App\Domain\Trip\StopData;
use App\Domain\Trip\TripData;
use App\Domain\Trip\TripStatus;
use App\Domain\Trip\VehicleNotAvailable;
use App\Entity\City;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Repository\TripRepository;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-08 : publier un trajet avec étapes. Un test par règle de publication.
 */
final class PublishTripTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+01:00';

    private User $driver;
    private Vehicle $vehicle;
    private City $agadir;
    private City $essaouira;
    private City $safi;
    private City $casablanca;

    protected function setUp(): void
    {
        self::bootKernel();
        static::mockTime(self::NOW);

        $this->driver = UserFactory::createOne();
        $this->vehicle = VehicleFactory::createOne(['owner' => $this->driver, 'seats' => 4]);
        $this->agadir = CityFactory::createOne(['name' => 'Agadir']);
        $this->essaouira = CityFactory::createOne(['name' => 'Essaouira']);
        $this->safi = CityFactory::createOne(['name' => 'Safi']);
        $this->casablanca = CityFactory::createOne(['name' => 'Casablanca']);
    }

    public function testLeTrajetPublieAEtapesEtTronconsDansLOrdre(): void
    {
        $trip = $this->publish($this->exampleFromTheBrief());

        self::assertSame(TripStatus::Published, $trip->getStatus());
        self::assertSame(['Agadir', 'Essaouira', 'Safi', 'Casablanca'], array_map(
            static fn ($stop): string => $stop->getCity()->getName(),
            $trip->getStops(),
        ));
        self::assertSame([0, 1, 2, 3], array_map(static fn ($stop): int => $stop->getPosition(), $trip->getStops()));

        $segments = $trip->getSegments();
        self::assertCount(3, $segments);
        self::assertSame([12_500, 9_500, 17_000], array_map(static fn ($s): int => $s->getPriceCents(), $segments));
        self::assertSame('Essaouira', $segments[1]->getFromStop()->getCity()->getName());
        self::assertSame('Safi', $segments[1]->getToStop()->getCity()->getName());
        foreach ($segments as $segment) {
            self::assertSame(3, $segment->getCapacity(), 'Chaque tronçon offre les places proposées.');
            self::assertSame(0, $segment->getSeatsBooked());
        }
    }

    public function testLesHorairesSontEnregistresEnUtc(): void
    {
        $trip = $this->publish($this->exampleFromTheBrief());

        self::getContainer()->get('doctrine')->getManager()->clear();
        $reloaded = self::getContainer()->get(TripRepository::class)->find($trip->getId());
        self::assertNotNull($reloaded);

        // 08:00 à +01:00 = 07:00 UTC.
        self::assertSame('2026-12-02 07:00', $reloaded->getDepartureAt()->format('Y-m-d H:i'));
        self::assertSame('UTC', $reloaded->getDepartureAt()->getTimezone()->getName());
    }

    public function testDesSaPublicationLeTrajetApparaitDansLesTrajetsAVenir(): void
    {
        $trip = $this->publish($this->exampleFromTheBrief());

        $upcoming = self::getContainer()->get(TripRepository::class)->findUpcomingPublished(new \DateTimeImmutable(self::NOW));

        self::assertSame([$trip->getId()], array_map(static fn (Trip $t): ?int => $t->getId(), $upcoming));
    }

    /**
     * @return iterable<string, array{\Closure(self): TripData, string, string}>
     */
    public static function brokenRules(): iterable
    {
        yield 'au moins 2 étapes' => [
            static fn (self $t): TripData => $t->data([$t->stop('agadir', '08:00')]),
            'stops', 'Un trajet a au moins 2 étapes : le départ et l\'arrivée.',
        ];
        yield 'au plus 8 étapes' => [
            static fn (self $t): TripData => $t->data(array_map(
                static fn (int $i): StopData => StopData::of(CityFactory::createOne(), new \DateTimeImmutable(\sprintf('2026-12-02 %02d:00:00+01:00', 8 + $i)), 0 === $i ? null : 1_000),
                range(0, 8),
            )),
            'stops', 'Un trajet a au plus 8 étapes.',
        ];
        yield 'horaires dans l\'ordre' => [
            static fn (self $t): TripData => $t->data([$t->stop('agadir', '08:00'), $t->stop('safi', '12:00', 9_500), $t->stop('casablanca', '11:00', 17_000)]),
            'stops[2].at', 'Chaque étape doit être après la précédente.',
        ];
        yield 'deux étapes à la même heure' => [
            static fn (self $t): TripData => $t->data([$t->stop('agadir', '08:00'), $t->stop('safi', '08:00', 9_500)]),
            'stops[1].at', 'Chaque étape doit être après la précédente.',
        ];
        yield 'une ville une seule fois' => [
            static fn (self $t): TripData => $t->data([$t->stop('agadir', '08:00'), $t->stop('safi', '10:00', 9_500), $t->stop('agadir', '12:00', 9_500)]),
            'stops[2].city', 'Cette ville figure déjà dans le trajet.',
        ];
        yield 'départ dans le futur' => [
            static fn (self $t): TripData => $t->data([$t->stop('agadir', '09:59', null, '2026-12-01'), $t->stop('safi', '12:00', 9_500, '2026-12-01')]),
            'stops[0].at', 'Le départ doit être dans le futur.',
        ];
        yield 'places dans la limite du véhicule' => [
            static fn (self $t): TripData => $t->data([$t->stop('agadir', '08:00'), $t->stop('safi', '12:00', 9_500)], seats: 5),
            'seats', 'Ce véhicule n\'offre que 4 places passagers.',
        ];
        yield 'prix de chaque tronçon' => [
            static fn (self $t): TripData => $t->data([$t->stop('agadir', '08:00'), $t->stop('safi', '12:00')]),
            'stops[1].priceCents', 'Indiquez le prix de ce tronçon.',
        ];
        yield 'prix plafonné à 2 000 DH' => [
            static fn (self $t): TripData => $t->data([$t->stop('agadir', '08:00'), $t->stop('safi', '12:00', 200_001)]),
            'stops[1].priceCents', "Un tronçon coûte au plus 2\u{202F}000,00\u{00A0}DH par place.",
        ];
        yield 'prix positif' => [
            static fn (self $t): TripData => $t->data([$t->stop('agadir', '08:00'), $t->stop('safi', '12:00', 0)]),
            'stops[1].priceCents', 'Le prix doit être supérieur à 0.',
        ];
    }

    /**
     * @param \Closure(self): TripData $data
     */
    #[DataProvider('brokenRules')]
    public function testUneRegleNonRespecteeEmpecheLaPublication(\Closure $data, string $path, string $message): void
    {
        try {
            $this->publish($data($this));
            self::fail('La publication aurait dû être refusée.');
        } catch (InvalidTripPlan $e) {
            $violations = array_map(
                static fn ($v): string => $v->getPropertyPath().' : '.$v->getMessage(),
                iterator_to_array($e->violations),
            );
            self::assertContains("$path : $message", $violations);
        }

        self::assertSame(0, self::getContainer()->get(TripRepository::class)->count([]));
    }

    public function testLeDepartJusteApresMaintenantEstAccepte(): void
    {
        $trip = $this->publish($this->data([$this->stop('agadir', '10:01', null, '2026-12-01'), $this->stop('safi', '12:00', 9_500, '2026-12-01')]));

        self::assertNotNull($trip->getId());
    }

    public function testUnTronconA2000DhPileEstAccepte(): void
    {
        $trip = $this->publish($this->data([$this->stop('agadir', '08:00'), $this->stop('safi', '12:00', 200_000)]));

        self::assertSame(200_000, $trip->getSegments()[0]->getPriceCents());
    }

    public function testLaBaseRefuseUnTronconAuDelaDuPlafond(): void
    {
        $trip = new Trip($this->driver, $this->vehicle, 2, new \DateTimeImmutable(self::NOW));
        $trip->addStop($this->agadir, new \DateTimeImmutable('2026-12-02 08:00+01:00'));
        $trip->addStop($this->safi, new \DateTimeImmutable('2026-12-02 10:00+01:00'), 200_001);
        $em = self::getContainer()->get('doctrine')->getManager();
        $em->persist($trip);

        $this->expectException(\Doctrine\DBAL\Exception\DriverException::class);
        $em->flush();
    }

    public function testOnNePublieQuAvecSonPropreVehicule(): void
    {
        $data = $this->exampleFromTheBrief();
        $data->vehicle = VehicleFactory::createOne(['seats' => 4]);

        $this->expectException(VehicleNotAvailable::class);
        $this->publish($data);
    }

    public function testLaBaseRefuseLaMemeVilleDeuxFoisDansUnTrajet(): void
    {
        $trip = new Trip($this->driver, $this->vehicle, 2, new \DateTimeImmutable(self::NOW));
        $trip->addStop($this->agadir, new \DateTimeImmutable('2026-12-02 08:00+01:00'));
        $trip->addStop($this->agadir, new \DateTimeImmutable('2026-12-02 10:00+01:00'), 1_000);
        $em = self::getContainer()->get('doctrine')->getManager();
        $em->persist($trip);

        $this->expectException(\Doctrine\DBAL\Exception\UniqueConstraintViolationException::class);
        $em->flush();
    }

    private function exampleFromTheBrief(): TripData
    {
        return $this->data([
            $this->stop('agadir', '08:00'),
            $this->stop('essaouira', '10:30', 12_500),
            $this->stop('safi', '12:30', 9_500),
            $this->stop('casablanca', '15:30', 17_000),
        ]);
    }

    /**
     * @param list<StopData> $stops
     */
    public function data(array $stops, int $seats = 3): TripData
    {
        $data = new TripData();
        $data->vehicle = $this->vehicle;
        $data->seats = $seats;
        $data->stops = $stops;

        return $data;
    }

    public function stop(string $city, string $time, ?int $priceCents = null, string $day = '2026-12-02'): StopData
    {
        $entity = $this->{$city};
        \assert($entity instanceof City);

        return StopData::of($entity, new \DateTimeImmutable("$day $time:00+01:00"), $priceCents);
    }

    private function publish(TripData $data): Trip
    {
        return self::getContainer()->get(PublishTrip::class)($this->driver, $data);
    }
}
