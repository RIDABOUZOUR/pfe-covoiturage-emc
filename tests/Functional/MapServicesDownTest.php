<?php

namespace App\Tests\Functional;

use App\Domain\Routing\Router;
use App\Entity\City;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Repository\TripRepository;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-30 : sans les services de carte, la plateforme continue de fonctionner. Une distance estimée est signalée
 * par un bandeau, et une panne ne donne jamais de page d'erreur.
 */
final class MapServicesDownTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private User $driver;
    private Vehicle $vehicle;
    private City $agadir;
    private City $essaouira;
    private City $safi;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot(); // garde le faux Router d'une requête à l'autre
        static::mockTime('2026-12-01 10:00:00+00:00');
        $this->driver = UserFactory::createOne();
        $this->vehicle = VehicleFactory::createOne(['owner' => $this->driver, 'seats' => 4]);
        $this->agadir = CityFactory::createOne(['name' => 'Agadir', 'latitude' => '30.427800', 'longitude' => '-9.598100']);
        $this->essaouira = CityFactory::createOne(['name' => 'Essaouira', 'latitude' => '31.508500', 'longitude' => '-9.759500']);
        $this->safi = CityFactory::createOne(['name' => 'Safi', 'latitude' => '32.299400', 'longitude' => '-9.237200']);
    }

    public function testUneDistanceEstimeeEstSignaleeSurLaFicheDuTrajet(): void
    {
        $trip = $this->tripWithEstimate();

        $this->client->request('GET', '/trajets/'.$trip->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.distance-estimated', "Distance estimée à vol d'oiseau (≈\u{00A0}289\u{00A0}km)");
        self::assertSelectorTextContains('.route-length', "estimation à vol d'oiseau");
        self::assertSelectorTextContains('figcaption.trip-map-note', 'la distance est estimée');
    }

    public function testLEspaceConducteurMarqueLesTronconsEstimes(): void
    {
        $trip = $this->tripWithEstimate();
        $this->client->loginUser($this->driver);

        $crawler = $this->client->request('GET', '/mes-trajets/'.$trip->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.distance-estimated');
        self::assertSelectorTextContains('.route-length', '(estimation)');
        self::assertSame(["157\u{00A0}km", "≈ 131\u{00A0}km"], $crawler->filter('.segment-distance')->each(static fn ($node): string => $node->text()));
    }

    public function testUnItineraireRoutierNAffichePasDeBandeau(): void
    {
        $trip = TripFactory::new()->through([$this->agadir, $this->essaouira], new \DateTimeImmutable('2026-12-02 08:00:00+00:00'))
            ->create(['vehicle' => $this->vehicle]);
        $this->edit($trip, static fn (Trip $t) => $t->setRoute(173_000, 7_500, '[]'));

        $this->client->request('GET', '/trajets/'.$trip->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.distance-estimated');
    }

    public function testPublierPendantUnePanneDOsrmReussitAvecUneDistanceEstimee(): void
    {
        // Pas de faux Router : le vrai OsrmRouter reçoit la réponse vide de NoInternetResponseFactory, donc une panne.
        $this->client->loginUser($this->driver);

        $this->publish();

        $trip = self::getContainer()->get(TripRepository::class)->findOneBy([]);
        self::assertNotNull($trip);
        self::assertResponseRedirects(\sprintf('/mes-trajets/%d', $trip->getId()));
        self::assertTrue($trip->isDistanceEstimated());
        self::assertSame(157_495, $trip->getDistanceM());
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.distance-estimated');
    }

    public function testUneErreurInattendueDuCalculDItineraireNEmpechePasLaPublication(): void
    {
        self::getContainer()->set(Router::class, new class implements Router {
            public function route(\App\Domain\Geography\GeoPoint $from, \App\Domain\Geography\GeoPoint $to): never
            {
                throw new \RuntimeException('cache indisponible');
            }
        });
        $this->client->loginUser($this->driver);

        $this->publish();

        self::assertResponseRedirects();
        $trip = self::getContainer()->get(TripRepository::class)->findOneBy([]);
        self::assertNotNull($trip);
        self::assertTrue($trip->isDistanceEstimated());
    }

    private function publish(): void
    {
        $crawler = $this->client->request('GET', '/trajets/publier');
        self::assertResponseIsSuccessful();
        $this->client->request('POST', '/trajets/publier', ['trip' => [
            'vehicle' => (string) $this->vehicle->getId(),
            'seats' => '3',
            'stops' => [
                ['city' => (string) $this->agadir->getId(), 'at' => '2026-12-02T08:00'],
                ['city' => (string) $this->essaouira->getId(), 'at' => '2026-12-02T10:30', 'priceCents' => '120'],
            ],
            '_token' => $crawler->filter('input[name="trip[_token]"]')->attr('value'),
        ]]);
    }

    private function tripWithEstimate(): Trip
    {
        $trip = TripFactory::new()->through([$this->agadir, $this->essaouira, $this->safi], new \DateTimeImmutable('2026-12-02 08:00:00+00:00'))
            ->create(['vehicle' => $this->vehicle]);
        $this->edit($trip, static function (Trip $t): void {
            [$first, $second] = $t->getSegments();
            $first->setDistanceM(157_495);
            $second->setDistanceM(131_068, true);
            $t->setRoute(288_563, null, null, true);
        });

        return $trip;
    }

    /**
     * @param \Closure(Trip): void $change
     */
    private function edit(Trip $trip, \Closure $change): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $entity = $em->find(Trip::class, $trip->getId());
        \assert($entity instanceof Trip);
        $change($entity);
        $em->flush();
        $em->clear();
    }
}
