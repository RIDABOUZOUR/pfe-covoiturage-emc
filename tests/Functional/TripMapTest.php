<?php

namespace App\Tests\Functional;

use App\Entity\Trip;
use App\Entity\User;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-29 : la carte du trajet sur la fiche et dans l'espace conducteur. Le JavaScript (Leaflet) n'est pas exécuté
 * ici : on vérifie les données que la page lui donne ; l'affichage est vérifié à la main.
 */
final class TripMapTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private User $driver;
    private Trip $trip;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::mockTime('2026-12-01 10:00:00+00:00');
        $this->driver = UserFactory::createOne();
        $this->trip = TripFactory::new()
            ->through([
                CityFactory::createOne(['name' => 'Agadir', 'latitude' => '30.427800', 'longitude' => '-9.598100']),
                CityFactory::createOne(['name' => 'Essaouira', 'latitude' => '31.508500', 'longitude' => '-9.759500']),
                CityFactory::createOne(['name' => 'Safi', 'latitude' => '32.299400', 'longitude' => '-9.237200']),
            ], new \DateTimeImmutable('2026-12-02 08:00:00+00:00'))
            ->create(['vehicle' => VehicleFactory::createOne(['owner' => $this->driver, 'seats' => 4])]);
    }

    public function testLaFicheMontreLaCarteAvecLeTraceLesEtapesEtLaMentionOpenStreetMap(): void
    {
        $this->saveRoute('[[-9.5981,30.4278],[-9.7,31.0],[-9.7595,31.5085],[-9.2372,32.2994]]');

        $map = $this->mapOn('/trajets/'.$this->trip->getId());

        self::assertSame('Carte du trajet Agadir → Essaouira → Safi', $map->attr('aria-label'));
        self::assertSame([
            ['name' => 'Agadir', 'lat' => 30.4278, 'lng' => -9.5981, 'role' => 'origin'],
            ['name' => 'Essaouira', 'lat' => 31.5085, 'lng' => -9.7595, 'role' => 'stop'],
            ['name' => 'Safi', 'lat' => 32.2994, 'lng' => -9.2372, 'role' => 'destination'],
        ], json_decode((string) $map->attr('data-trip-map-stops-value'), true));
        self::assertCount(4, json_decode((string) $map->attr('data-trip-map-route-value'), true));
        self::assertSame('https://tile.openstreetmap.org/{z}/{x}/{y}.png', $map->attr('data-trip-map-tile-url-value'));
        self::assertStringContainsString('OpenStreetMap</a> contributors', (string) $map->attr('data-trip-map-attribution-value'));
        self::assertStringContainsString('https://www.openstreetmap.org/copyright', (string) $map->attr('data-trip-map-attribution-value'));
        self::assertSelectorNotExists('figcaption.trip-map-note');
        // US-30 : la note « Fond de carte indisponible » est là, cachée, pour le contrôleur trip-map.
        self::assertSelectorExists('.trip-map-tiles-down[hidden]');
    }

    public function testSansTraceLaCarteRelieLesEtapesEnLigneDroiteEtLeDit(): void
    {
        $map = $this->mapOn('/trajets/'.$this->trip->getId());

        // Une liste vide et non null : le type Array de Stimulus refuse null et la carte ne s'afficherait pas.
        self::assertSame('[]', $map->attr('data-trip-map-route-value'));
        self::assertSelectorTextContains('figcaption.trip-map-note', 'Tracé routier indisponible : les étapes sont reliées en ligne droite.');
    }

    public function testLEspaceConducteurMontreLaMemeCarte(): void
    {
        $this->saveRoute('[[-9.5981,30.4278],[-9.2372,32.2994]]');
        $this->client->loginUser($this->driver);

        $map = $this->mapOn('/mes-trajets/'.$this->trip->getId());

        self::assertSelectorTextContains('#map-title', 'Carte du trajet');
        self::assertCount(3, json_decode((string) $map->attr('data-trip-map-stops-value'), true));
        self::assertCount(2, json_decode((string) $map->attr('data-trip-map-route-value'), true));
    }

    private function mapOn(string $url): Crawler
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $map = $crawler->filter('[data-controller="trip-map"]');
        self::assertCount(1, $map, 'Une seule carte sur la page.');

        return $map;
    }

    private function saveRoute(string $geometry): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $trip = $em->find(Trip::class, $this->trip->getId());
        \assert($trip instanceof Trip);
        $trip->setRoute(300_000, 12_000, $geometry);
        $em->flush();
        $em->clear();
    }
}
