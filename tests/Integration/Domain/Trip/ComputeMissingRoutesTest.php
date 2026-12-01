<?php

namespace App\Tests\Integration\Domain\Trip;

use App\Domain\Routing\RouteLeg;
use App\Domain\Routing\Router;
use App\Domain\Trip\ComputeMissingRoutes;
use App\Domain\Trip\TripStatus;
use App\Entity\City;
use App\Entity\Trip;
use App\Repository\TripRepository;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Support\StubRouter;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-29 : app:trips:route calcule l'itinéraire des trajets publiés qui n'en ont pas, pour leur carte.
 */
final class ComputeMissingRoutesTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private City $agadir;
    private City $essaouira;
    private City $safi;

    protected function setUp(): void
    {
        self::bootKernel();
        static::mockTime('2026-12-01 10:00:00+00:00');
        $this->agadir = CityFactory::createOne(['name' => 'Agadir', 'latitude' => '30.427800', 'longitude' => '-9.598100']);
        $this->essaouira = CityFactory::createOne(['name' => 'Essaouira', 'latitude' => '31.508500', 'longitude' => '-9.759500']);
        $this->safi = CityFactory::createOne(['name' => 'Safi', 'latitude' => '32.299400', 'longitude' => '-9.237200']);
    }

    public function testLesTrajetsPubliesSansDistanceRecoiventLeurItineraire(): void
    {
        $router = $this->routes();
        $trip = $this->trip([$this->agadir, $this->essaouira, $this->safi]);

        $report = $this->compute();

        self::assertSame([$trip->getId()], $report->computed);
        $saved = $this->reload($trip);
        self::assertSame(301_400, $saved->getDistanceM());
        self::assertSame(12_900, $saved->getDurationS());
        self::assertSame([173_000, 128_400], array_map(static fn ($s): ?int => $s->getDistanceM(), $saved->getSegments()));
        self::assertSame(['Agadir>Essaouira', 'Essaouira>Safi'], $router->asked);
    }

    public function testUnTrajetQuiADejaSaDistanceOuQuiEstAnnuleEstIgnore(): void
    {
        $router = $this->routes();
        $withRoute = $this->trip([$this->agadir, $this->essaouira]);
        $this->setRoute($withRoute, 173_000);
        $this->trip([$this->essaouira, $this->safi], TripStatus::Cancelled);

        $report = $this->compute();

        self::assertSame([], $report->itineraries);
        self::assertSame([], $router->asked);
    }

    public function testUnTronconImpossibleDonneUneDistanceEstimee(): void
    {
        // US-30 : le tronçon sans itinéraire est estimé à vol d'oiseau × 1,3, le trajet est marqué estimé.
        $this->routes(['Agadir>Essaouira' => new RouteLeg(173_000, 7_500)]);
        $trip = $this->trip([$this->agadir, $this->essaouira, $this->safi]);

        $report = $this->compute();

        self::assertSame([$trip->getId()], $report->estimated);
        self::assertSame([], $report->computed);
        $saved = $this->reload($trip);
        self::assertSame(173_000 + 131_068, $saved->getDistanceM());
        self::assertTrue($saved->isDistanceEstimated());
        self::assertNull($saved->getDurationS());
    }

    public function testUnTrajetEstimeRecoitSonVraiItineraireQuandOsrmRepond(): void
    {
        $router = $this->routes();
        $trip = $this->trip([$this->agadir, $this->essaouira]);
        $this->setRoute($trip, 157_495, true);

        $report = $this->compute();

        self::assertSame([$trip->getId()], $report->computed);
        $saved = $this->reload($trip);
        self::assertSame(173_000, $saved->getDistanceM());
        self::assertFalse($saved->isDistanceEstimated());
        self::assertSame(7_500, $saved->getDurationS());
        self::assertSame(['Agadir>Essaouira'], $router->asked);
    }

    public function testUnTrajetEstimeGardeSonEstimationSiOsrmEstEncoreEnPanne(): void
    {
        self::getContainer()->set(Router::class, new StubRouter(down: true));
        $trip = $this->trip([$this->agadir, $this->essaouira]);
        $this->setRoute($trip, 157_495, true);

        $report = $this->compute();

        self::assertSame([$trip->getId()], $report->failed);
        $saved = $this->reload($trip);
        self::assertSame(157_495, $saved->getDistanceM());
        self::assertTrue($saved->isDistanceEstimated());
    }

    public function testLeModeEssaiNeDemandeEtNEcritRien(): void
    {
        $router = $this->routes();
        $trip = $this->trip([$this->agadir, $this->essaouira]);

        $report = self::getContainer()->get(ComputeMissingRoutes::class)(100, true);

        self::assertSame([(int) $trip->getId() => 'Agadir → Essaouira'], $report->itineraries);
        self::assertSame([], $router->asked);
        self::assertNull($this->reload($trip)->getDistanceM());
    }

    public function testLaCommandeResumeEtUneSecondeExecutionNeDemandeRien(): void
    {
        $router = $this->routes();
        $this->trip([$this->agadir, $this->essaouira]);
        $tester = new CommandTester(new Application(self::$kernel)->find('app:trips:route'));

        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 trajet(s) : 1 calculé(s), 0 estimé(s), 0 sans itinéraire', preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '');

        $tester->execute([]);
        self::assertStringContainsString('Tous les trajets publiés ont déjà leur itinéraire.', $tester->getDisplay());
        self::assertSame(['Agadir>Essaouira'], $router->asked);
    }

    /**
     * @param array<string, RouteLeg>|null $answers
     */
    private function routes(?array $answers = null): StubRouter
    {
        $router = new StubRouter($answers ?? [
            'Agadir>Essaouira' => new RouteLeg(173_000, 7_500),
            'Essaouira>Safi' => new RouteLeg(128_400, 5_400),
        ]);
        self::getContainer()->set(Router::class, $router);

        return $router;
    }

    /**
     * @param list<City> $cities
     */
    private function trip(array $cities, TripStatus $status = TripStatus::Published): Trip
    {
        return TripFactory::new()->through($cities, new \DateTimeImmutable('2026-12-02 08:00:00+00:00'))->create(['status' => $status]);
    }

    private function setRoute(Trip $trip, int $distanceM, bool $estimated = false): void
    {
        $em = self::getContainer()->get('doctrine')->getManager();
        $entity = $em->find(Trip::class, $trip->getId());
        \assert($entity instanceof Trip);
        $estimated ? $entity->setRoute($distanceM, null, null, true) : $entity->setRoute($distanceM, 7_500, '[]');
        $em->flush();
    }

    private function compute(): \App\Domain\Trip\MissingRoutesReport
    {
        return self::getContainer()->get(ComputeMissingRoutes::class)();
    }

    private function reload(Trip $trip): Trip
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
        $reloaded = self::getContainer()->get(TripRepository::class)->find($trip->getId());
        self::assertNotNull($reloaded);

        return $reloaded;
    }
}
