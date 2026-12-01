<?php

namespace App\Tests\Functional;

use App\Domain\Trip\TripStatus;
use App\Entity\City;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Repository\TripRepository;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-08 : publier un trajet avec étapes, depuis le formulaire.
 */
final class PublishTripTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private User $driver;
    private Vehicle $vehicle;
    private City $agadir;
    private City $essaouira;
    private City $casablanca;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::mockTime('2026-12-01 10:00:00+01:00');

        $this->driver = UserFactory::createOne(['firstName' => 'Youssef']);
        $this->vehicle = VehicleFactory::createOne(['owner' => $this->driver, 'seats' => 4]);
        $this->agadir = CityFactory::createOne(['name' => 'Agadir']);
        $this->essaouira = CityFactory::createOne(['name' => 'Essaouira']);
        $this->casablanca = CityFactory::createOne(['name' => 'Casablanca']);
        $this->client->loginUser($this->driver);
    }

    public function testLeConducteurPublieUnTrajetQuiApparaitAussitotALAccueil(): void
    {
        $this->submit([
            [$this->agadir, '2026-12-02T08:00', null],
            [$this->essaouira, '2026-12-02T10:30', '125'],
            [$this->casablanca, '2026-12-02T15:30', '265,50'],
        ]);

        $trip = self::getContainer()->get(TripRepository::class)->findOneBy([]);
        self::assertNotNull($trip);
        self::assertResponseRedirects(\sprintf('/mes-trajets/%d', $trip->getId()));
        $this->client->followRedirect();
        self::assertSelectorTextSame('[role=status]', 'Trajet publié : il est visible par les passagers.');

        $this->client->request('GET', '/');
        self::assertSelectorTextContains('.trips', 'Agadir → Casablanca');
        self::assertSelectorTextContains('.trips', 'via Essaouira');
        self::assertSelectorTextContains('.trips', 'mercredi 2 décembre à 08:00');
        self::assertSelectorTextContains('.trips', "390,50\u{00A0}DH");

        self::assertSame(TripStatus::Published, $trip->getStatus());
        self::assertSame([12_500, 26_550], array_map(static fn ($s): int => $s->getPriceCents(), $trip->getSegments()));
    }

    public function testUneRegleNonRespecteeEstSignaleeSurLEtapeConcernee(): void
    {
        $this->submit([
            [$this->agadir, '2026-12-02T08:00', null],
            [$this->casablanca, '2026-12-02T07:00', '100'],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Chaque étape doit être après la précédente.');
        self::assertSame(0, self::getContainer()->get(TripRepository::class)->count([]));
    }

    public function testOnNePeutPasChoisirLeVehiculeDUnAutre(): void
    {
        $other = VehicleFactory::createOne(['seats' => 4]);

        $this->submit([
            [$this->agadir, '2026-12-02T08:00', null],
            [$this->casablanca, '2026-12-02T12:00', '100'],
        ], vehicle: $other);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Choisissez l\'un de vos véhicules.');
    }

    public function testUnCompteSansVehiculeEstInviteAEnEnregistrerUn(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/trajets/publier');

        self::assertResponseRedirects('/vehicules/nouveau');
        $this->client->followRedirect();
        self::assertSelectorTextSame('[role=status]', 'Enregistrez d\'abord un véhicule pour publier un trajet.');
    }

    public function testUnVisiteurEstInviteASeConnecter(): void
    {
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', '/trajets/publier');

        self::assertResponseRedirects('/connexion');
    }

    public function testLAccueilNeMontreNiTrajetPasseNiTrajetAnnule(): void
    {
        $now = new \DateTimeImmutable('2026-12-01 10:00:00+01:00');
        TripFactory::new()->through([$this->agadir, $this->casablanca], $now->modify('+1 day'))->create();
        TripFactory::new()->through([$this->essaouira, $this->casablanca], $now->modify('-1 day'))->create();
        TripFactory::new()->through([$this->casablanca, $this->agadir], $now->modify('+2 days'))->create(['status' => TripStatus::Cancelled]);

        $crawler = $this->client->request('GET', '/');

        self::assertCount(1, $crawler->filter('.trip'));
        self::assertSelectorTextContains('.trips', 'Agadir → Casablanca');
    }

    /**
     * @param list<array{City, string, ?string}> $stops
     */
    private function submit(array $stops, ?Vehicle $vehicle = null, string $seats = '3'): void
    {
        $crawler = $this->client->request('GET', '/trajets/publier');
        self::assertResponseIsSuccessful();
        $token = $crawler->filter('input[name="trip[_token]"]')->attr('value');

        $values = ['vehicle' => (string) ($vehicle ?? $this->vehicle)->getId(), 'seats' => $seats, 'stops' => [], '_token' => $token];
        foreach ($stops as $i => [$city, $at, $price]) {
            $values['stops'][$i] = ['city' => (string) $city->getId(), 'at' => $at];
            if (null !== $price) {
                $values['stops'][$i]['priceCents'] = $price;
            }
        }

        $this->client->request('POST', '/trajets/publier', ['trip' => $values]);
    }
}
