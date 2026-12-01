<?php

namespace App\Tests\Functional;

use App\Domain\Routing\RouteLeg;
use App\Domain\Routing\Router;
use App\Entity\City;
use App\Entity\User;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use App\Tests\Support\StubRouter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-28 : le bouton « Suggérer les prix » demande au serveur un prix par tronçon, qui répond en JSON.
 * Le Router est remplacé par un faux : aucun test n'appelle OSRM.
 */
final class PriceSuggestionTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private User $driver;
    private City $agadir;
    private City $essaouira;
    private City $safi;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot(); // garde le faux Router et la session d'une requête à l'autre
        static::mockTime('2026-12-01 10:00:00+00:00');
        $this->driver = UserFactory::createOne();
        VehicleFactory::createOne(['owner' => $this->driver, 'seats' => 4]);
        $this->agadir = CityFactory::createOne(['name' => 'Agadir', 'latitude' => '30.427800', 'longitude' => '-9.598100']);
        $this->essaouira = CityFactory::createOne(['name' => 'Essaouira', 'latitude' => '31.508500', 'longitude' => '-9.759500']);
        $this->safi = CityFactory::createOne(['name' => 'Safi', 'latitude' => '32.299400', 'longitude' => '-9.237200']);
    }

    public function testLeFormulaireDePublicationAfficheLeBouton(): void
    {
        $this->client->loginUser($this->driver);

        $crawler = $this->client->request('GET', '/trajets/publier');

        self::assertSelectorTextContains('button[data-action="price-suggest#suggest"]', 'Suggérer les prix');
        self::assertSame('/trajets/prix-suggeres', $crawler->filter('[data-price-suggest-url-value]')->attr('data-price-suggest-url-value'));
        self::assertSelectorExists('[data-price-suggest-target=status][aria-live=polite]');
        // Une zone de suggestion par tronçon, aussi dans le modèle des étapes ajoutées.
        self::assertCount(1, $crawler->filter('.trip-stop [data-price-hint]'));
        self::assertStringContainsString('data-price-hint', (string) $crawler->filter('[data-trip-stops-prototype-value]')->attr('data-trip-stops-prototype-value'));
    }

    public function testLeConducteurRecoitUnPrixParTronconAvecDistanceEtDuree(): void
    {
        $router = $this->stubRouter(new StubRouter([
            'Agadir>Essaouira' => new RouteLeg(173_000, 7_512),
            'Essaouira>Safi' => new RouteLeg(128_400, 5_400),
        ]));
        $token = $this->loginAsDriver();

        $data = $this->suggest([$this->agadir, $this->essaouira, $this->safi], $token);

        self::assertResponseIsSuccessful();
        self::assertTrue($data['complete']);
        self::assertSame(['Agadir>Essaouira', 'Essaouira>Safi'], $router->asked);
        self::assertSame([
            ['priceCents' => 12_500, 'inputValue' => '125,00', 'estimated' => false, 'label' => "Suggéré : 125,00\u{00A0}DH (173\u{00A0}km, 2\u{00A0}h\u{00A0}05)"],
            ['priceCents' => 9_000, 'inputValue' => '90,00', 'estimated' => false, 'label' => "Suggéré : 90,00\u{00A0}DH (128\u{00A0}km, 1\u{00A0}h\u{00A0}30)"],
        ], $data['segments']);
    }

    public function testUnTronconSansItineraireEstEstimeAVolDOiseauEtSignale(): void
    {
        // US-30 (remplace la règle d'US-28) : le tronçon n'est plus laissé sans suggestion.
        $this->stubRouter(new StubRouter(['Agadir>Essaouira' => new RouteLeg(173_000, 7_512)]));
        $token = $this->loginAsDriver();

        $data = $this->suggest([$this->agadir, $this->essaouira, $this->safi], $token);

        self::assertResponseIsSuccessful();
        self::assertFalse($data['complete']);
        self::assertTrue($data['estimated']);
        // Essaouira → Safi : 100,8 km à vol d'oiseau × 1,3 = 131 km, donc 95 DH.
        self::assertSame(['priceCents' => 9_500, 'inputValue' => '95,00', 'estimated' => true, 'label' => "Suggéré : 95,00\u{00A0}DH (≈\u{00A0}131\u{00A0}km, estimation à vol d'oiseau)"], $data['segments'][1]);
        self::assertFalse($data['segments'][0]['estimated']);
        self::assertSame('Le calcul d\'itinéraire n\'a pas abouti : certains prix sont estimés à vol d\'oiseau. Vérifiez-les.', $data['message']);
    }

    public function testUnServiceEnPanneDonneDesPrixEstimesSansBloquer(): void
    {
        $this->stubRouter(new StubRouter(down: true));
        $token = $this->loginAsDriver();

        $data = $this->suggest([$this->agadir, $this->essaouira], $token);

        self::assertResponseIsSuccessful();
        // Agadir → Essaouira : 121,1 km à vol d'oiseau × 1,3 = 157 km, donc 115 DH.
        self::assertSame(11_500, $data['segments'][0]['priceCents']);
        self::assertTrue($data['segments'][0]['estimated']);
    }

    public function testDesVillesEnDoubleInconnuesOuTropPeuNombreusesSontRefusees(): void
    {
        $router = $this->stubRouter(new StubRouter());
        $token = $this->loginAsDriver();

        foreach ([[$this->agadir->getId()], [$this->agadir->getId(), $this->agadir->getId()], [$this->agadir->getId(), 999_999], [$this->agadir->getId(), 'abc']] as $ids) {
            $this->client->request('GET', '/trajets/prix-suggeres', ['villes' => $ids], [], ['HTTP_X_CSRF_TOKEN' => $token]);
            self::assertResponseStatusCodeSame(422);
        }
        self::assertSame([], $router->asked);
    }

    public function testUnAppelSansJetonCsrfValideEstRefuse(): void
    {
        $router = $this->stubRouter(new StubRouter());
        $this->loginAsDriver();

        $this->suggest([$this->agadir, $this->essaouira], null);
        self::assertResponseStatusCodeSame(403);
        $this->suggest([$this->agadir, $this->essaouira], 'faux-jeton');
        self::assertResponseStatusCodeSame(403);

        self::assertSame([], $router->asked);
    }

    public function testUnVisiteurOuUnCompteSansVehiculeNObtientRien(): void
    {
        $router = $this->stubRouter(new StubRouter());

        $this->suggest([$this->agadir, $this->essaouira], 'peu-importe');
        self::assertResponseRedirects('/connexion');

        $this->client->loginUser(UserFactory::createOne());
        $this->suggest([$this->agadir, $this->essaouira], 'peu-importe');
        self::assertResponseStatusCodeSame(403);

        self::assertSame([], $router->asked);
    }

    public function testUnTrajetReserveNAffichePasLeBouton(): void
    {
        $trip = TripFactory::new()
            ->through([$this->agadir, $this->essaouira], new \DateTimeImmutable('2026-12-02 08:00:00+00:00'))
            ->create(['vehicle' => VehicleFactory::createOne(['owner' => $this->driver, 'seats' => 4])]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->createQuery('UPDATE App\Entity\TripSegment s SET s.seatsBooked = 1 WHERE s.trip = :trip')->setParameter('trip', $trip->getId())->execute();
        $em->clear();
        $this->client->loginUser($this->driver);

        $crawler = $this->client->request('GET', \sprintf('/mes-trajets/%d/modifier', $trip->getId()));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('button[data-action="price-suggest#suggest"], [data-price-hint]'));
    }

    private function loginAsDriver(): string
    {
        $this->client->loginUser($this->driver);
        $crawler = $this->client->request('GET', '/trajets/publier');

        return (string) $crawler->filter('[data-price-suggest-token-value]')->attr('data-price-suggest-token-value');
    }

    /**
     * @param list<City> $cities
     *
     * @return array<string, mixed>
     */
    private function suggest(array $cities, ?string $token): array
    {
        $headers = ['HTTP_ACCEPT' => 'application/json'];
        if (null !== $token) {
            $headers['HTTP_X_CSRF_TOKEN'] = $token;
        }
        $this->client->request('GET', '/trajets/prix-suggeres', ['villes' => array_map(static fn (City $c): ?int => $c->getId(), $cities)], [], $headers);

        /** @var array<string, mixed> $data */
        $data = json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];

        return $data;
    }

    private function stubRouter(StubRouter $router): StubRouter
    {
        self::getContainer()->set(Router::class, $router);

        return $router;
    }
}
