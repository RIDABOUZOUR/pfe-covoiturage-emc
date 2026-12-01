<?php

namespace App\Tests\Integration\Domain\Trip;

use App\Domain\Routing\RouteLeg;
use App\Domain\Routing\Router;
use App\Domain\Trip\EditTrip;
use App\Domain\Trip\PublishTrip;
use App\Domain\Trip\StopData;
use App\Domain\Trip\TripData;
use App\Entity\City;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Repository\TripRepository;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use App\Tests\Support\StubRouter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-28 : la distance et la durée par la route sont enregistrées avec le trajet, sans jamais bloquer
 * la publication ni la modification.
 */
final class TripRouteTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private User $driver;
    private Vehicle $vehicle;
    private City $agadir;
    private City $essaouira;
    private City $safi;

    protected function setUp(): void
    {
        self::bootKernel();
        static::mockTime('2026-12-01 10:00:00+00:00');
        $this->driver = UserFactory::createOne();
        $this->vehicle = VehicleFactory::createOne(['owner' => $this->driver, 'seats' => 4]);
        $this->agadir = CityFactory::createOne(['name' => 'Agadir', 'latitude' => '30.427800', 'longitude' => '-9.598100']);
        $this->essaouira = CityFactory::createOne(['name' => 'Essaouira', 'latitude' => '31.508500', 'longitude' => '-9.759500']);
        $this->safi = CityFactory::createOne(['name' => 'Safi', 'latitude' => '32.299400', 'longitude' => '-9.237200']);
    }

    public function testLaPublicationEnregistreDistanceEtDureeDuTrajetEtDeChaqueTroncon(): void
    {
        $this->routes([
            'Agadir>Essaouira' => new RouteLeg(173_000, 7_500, [[-9.6, 30.4], [-9.7, 31.0], [-9.8, 31.5]]),
            'Essaouira>Safi' => new RouteLeg(128_400, 5_400, [[-9.8, 31.5], [-9.2, 32.3]]),
        ]);

        $trip = $this->reload($this->publish([$this->agadir, $this->essaouira, $this->safi]));

        self::assertSame(301_400, $trip->getDistanceM());
        self::assertSame(12_900, $trip->getDurationS());
        self::assertSame([173_000, 128_400], array_map(static fn ($s): ?int => $s->getDistanceM(), $trip->getSegments()));
        // Les tracés bout à bout, sans répéter le point commun à deux tronçons.
        self::assertSame('[[-9.6,30.4],[-9.7,31],[-9.8,31.5],[-9.2,32.3]]', $trip->getRouteGeometry());
        // Le prix reste celui du conducteur : la suggestion n'est jamais imposée.
        self::assertSame([10_000, 10_000], array_map(static fn ($s): int => $s->getPriceCents(), $trip->getSegments()));
    }

    public function testUnTronconSansItineraireEstEstimeEtLeTrajetMarqueEstime(): void
    {
        // US-30 (remplace la règle d'US-28) : Essaouira → Safi estimé à vol d'oiseau × 1,3 au lieu de rester vide.
        $this->routes(['Agadir>Essaouira' => new RouteLeg(173_000, 7_500, [[-9.6, 30.4], [-9.8, 31.5]])]);

        $trip = $this->reload($this->publish([$this->agadir, $this->essaouira, $this->safi]));

        self::assertSame(173_000 + 131_068, $trip->getDistanceM());
        self::assertTrue($trip->isDistanceEstimated());
        self::assertNull($trip->getDurationS(), 'Pas de durée sur une distance estimée.');
        self::assertNull($trip->getRouteGeometry(), 'Pas de tracé : la carte relie les étapes en ligne droite.');
        self::assertSame([173_000, 131_068], array_map(static fn ($s): ?int => $s->getDistanceM(), $trip->getSegments()));
        self::assertSame([false, true], array_map(static fn ($s): bool => $s->isDistanceEstimated(), $trip->getSegments()));
    }

    public function testUnServiceEnPanneNEmpechePasLaPublicationEtDonneUneEstimation(): void
    {
        self::getContainer()->set(Router::class, new StubRouter(down: true));

        $trip = $this->reload($this->publish([$this->agadir, $this->essaouira]));

        self::assertNotNull($trip->getId());
        self::assertSame(157_495, $trip->getDistanceM());
        self::assertTrue($trip->isDistanceEstimated());
    }

    public function testUnItineraireRoutierNEstPasMarqueEstime(): void
    {
        $this->routes(['Agadir>Essaouira' => new RouteLeg(173_000, 7_500)]);

        $trip = $this->reload($this->publish([$this->agadir, $this->essaouira]));

        self::assertFalse($trip->isDistanceEstimated());
        self::assertFalse($trip->getSegments()[0]->isDistanceEstimated());
    }

    public function testModifierLesEtapesRecalculeLaDistance(): void
    {
        $router = $this->routes([
            'Agadir>Essaouira' => new RouteLeg(173_000, 7_500),
            'Agadir>Safi' => new RouteLeg(295_000, 12_000),
        ]);
        $trip = $this->publish([$this->agadir, $this->essaouira]);

        $data = TripData::fromTrip($trip);
        $data->stops[1]->city = $this->safi;
        self::getContainer()->get(EditTrip::class)($this->driver, $trip, $data);

        $trip = $this->reload($trip);
        self::assertSame(295_000, $trip->getDistanceM());
        self::assertSame([295_000], array_map(static fn ($s): ?int => $s->getDistanceM(), $trip->getSegments()));
        self::assertSame(['Agadir>Essaouira', 'Agadir>Safi'], $router->asked);
    }

    public function testUneModificationSansItineraireRemplaceLaDistanceParUneEstimation(): void
    {
        $this->routes(['Agadir>Essaouira' => new RouteLeg(173_000, 7_500)]);
        $trip = $this->publish([$this->agadir, $this->essaouira]);

        $data = TripData::fromTrip($trip);
        $data->stops[1]->city = $this->safi; // Agadir → Safi : pas d'itinéraire, donc estimé
        self::getContainer()->get(EditTrip::class)($this->driver, $trip, $data);

        $trip = $this->reload($trip);
        self::assertNotSame(173_000, $trip->getDistanceM(), 'Une distance qui ne correspond plus aux étapes ne doit pas rester.');
        self::assertTrue($trip->isDistanceEstimated());
        self::assertNull($trip->getDurationS());
    }

    public function testUnDecalageDHoraireSurUnTrajetReserveNeRecalculeRien(): void
    {
        $router = $this->routes(['Agadir>Essaouira' => new RouteLeg(173_000, 7_500)]);
        $trip = $this->publish([$this->agadir, $this->essaouira]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->createQuery('UPDATE App\Entity\TripSegment s SET s.seatsBooked = 1 WHERE s.trip = :trip')->setParameter('trip', $trip)->execute();
        $trip = $this->reload($trip);

        $data = TripData::fromTrip($trip);
        $data->stops[1]->at = $data->stops[1]->at?->modify('+20 minutes');
        self::getContainer()->get(EditTrip::class)($trip->getDriver(), $trip, $data); // le conducteur relu avec le trajet

        self::assertSame(['Agadir>Essaouira'], $router->asked, 'Aucune nouvelle demande d\'itinéraire.');
        self::assertSame(173_000, $this->reload($trip)->getDistanceM());
    }

    /**
     * @param array<string, RouteLeg> $answers
     */
    private function routes(array $answers): StubRouter
    {
        $router = new StubRouter($answers);
        self::getContainer()->set(Router::class, $router);

        return $router;
    }

    /**
     * Un trajet le 2 décembre, une étape toutes les 3 heures à partir de 08:00, 100 DH le tronçon.
     *
     * @param list<City> $cities
     */
    private function publish(array $cities): Trip
    {
        $data = new TripData();
        $data->vehicle = $this->vehicle;
        $data->seats = 3;
        foreach ($cities as $i => $city) {
            $data->stops[] = StopData::of($city, new \DateTimeImmutable(\sprintf('2026-12-02 %02d:00:00+00:00', 8 + 3 * $i)), 0 === $i ? null : 10_000);
        }

        return self::getContainer()->get(PublishTrip::class)($this->driver, $data);
    }

    private function reload(Trip $trip): Trip
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $reloaded = self::getContainer()->get(TripRepository::class)->find($trip->getId());
        self::assertNotNull($reloaded);

        return $reloaded;
    }
}
