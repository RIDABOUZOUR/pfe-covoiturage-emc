<?php

namespace App\Tests\Functional;

use App\Domain\Trip\TripStatus;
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
 * US-14 : consulter un trajet avant de réserver.
 */
final class TripPageTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+00:00';

    private KernelBrowser $client;
    private User $driver;
    private Trip $trip;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::mockTime(self::NOW);
        $this->driver = UserFactory::createOne([
            'firstName' => 'Youssef',
            'lastName' => 'Alaoui',
            'email' => 'youssef.alaoui@example.test',
            'phone' => '+212612345678',
        ]);
        // Agadir 08:00 → Essaouira 10:00 → Safi 12:00 → Casablanca 14:00 le 2 décembre, 125/95/170 DH, 3 places.
        $this->trip = TripFactory::createOne([
            'vehicle' => VehicleFactory::createOne(['owner' => $this->driver, 'brand' => 'Dacia', 'model' => 'Logan', 'color' => 'Gris', 'plate' => '12345-A-6']),
            'stops' => [
                [CityFactory::createOne(['name' => 'Agadir']), new \DateTimeImmutable('2026-12-02 08:00:00+00:00'), null],
                [CityFactory::createOne(['name' => 'Essaouira']), new \DateTimeImmutable('2026-12-02 10:00:00+00:00'), 12_500],
                [CityFactory::createOne(['name' => 'Safi']), new \DateTimeImmutable('2026-12-02 12:00:00+00:00'), 9_500],
                [CityFactory::createOne(['name' => 'Casablanca']), new \DateTimeImmutable('2026-12-02 14:00:00+00:00'), 17_000],
            ],
        ]);
    }

    public function testLaDistanceEtLaDureeParLaRouteSAffichentQuandEllesSontConnues(): void
    {
        $this->client->request('GET', $this->url());
        self::assertSelectorNotExists('.route-length', 'Distance inconnue : rien n\'est affiché.');

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $trip = $em->find(Trip::class, $this->trip->getId());
        \assert($trip instanceof Trip);
        $trip->setRoute(461_200, 18_600, '[]');
        $trip->getSegments()[0]->setDistanceM(173_000);
        $em->flush();
        $em->clear();

        $this->client->request('GET', $this->url());
        self::assertSelectorTextSame('.route-length', "461\u{00A0}km par la route, environ 5\u{00A0}h\u{00A0}10 de conduite");

        $this->client->loginUser($this->driver);
        $this->client->request('GET', '/mes-trajets/'.$this->trip->getId());
        self::assertSelectorTextContains('.trip-summary .route-length', "461\u{00A0}km, environ 5\u{00A0}h\u{00A0}10 de route");
        self::assertSelectorTextSame('[data-segment="0"] .segment-distance', "173\u{00A0}km");
        self::assertSelectorNotExists('[data-segment="1"] .segment-distance');
    }

    public function testUnVisiteurVoitLesEtapesLesPrixLeVehiculeEtLeConducteur(): void
    {
        $this->client->request('GET', $this->url());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Agadir → Essaouira → Safi → Casablanca');
        self::assertSelectorTextSame('tr[data-segment="1"] th', 'Essaouira → Safi');
        self::assertSelectorTextContains('tr[data-segment="1"]', '10:00 → 12:00');
        self::assertSelectorTextContains('tr[data-segment="1"]', "95,00\u{00A0}DH");
        self::assertSelectorTextContains('.full-price', "390,00\u{00A0}DH");
        self::assertSelectorTextSame('.vehicle', 'Dacia Logan, gris');
        self::assertSelectorTextSame('.driver', 'Youssef A. · Pas encore d\'avis');
    }

    public function testNiLaPlaqueNiLEmailNiLeTelephoneNApparaissent(): void
    {
        $this->client->request('GET', $this->url());

        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('12345-A-6', $html);
        self::assertStringNotContainsString('youssef.alaoui@example.test', $html);
        self::assertStringNotContainsString('612345678', $html);
        self::assertStringNotContainsString('Alaoui', $html);
    }

    public function testParDefautLaPortionEstLeTrajetComplet(): void
    {
        $this->client->request('GET', $this->url());

        self::assertSelectorTextContains('.quote', "Agadir 08:00 → Casablanca 14:00 · 390,00\u{00A0}DH par place · 3 places restantes");
    }

    public function testUnePortionChoisieAfficheSonPrixSonTotalEtSesPlaces(): void
    {
        $this->client->request('GET', $this->url(['montee' => 1, 'descente' => 3, 'places' => 2]));

        self::assertSelectorTextSame('.quote strong', 'Essaouira 10:00 → Casablanca 14:00');
        self::assertSelectorTextSame('.quote .price', "265,00\u{00A0}DH par place · 530,00\u{00A0}DH pour 2 places");
        self::assertSelectorTextSame('.quote .free-seats', '3 places restantes');
    }

    public function testLesListesNeProposentQueDesEtapesValides(): void
    {
        static::mockTime('2026-12-02 09:00:00+00:00'); // Agadir est passée

        $crawler = $this->client->request('GET', $this->url(['montee' => 2, 'descente' => 3]));

        self::assertSame(['Essaouira (10:00)', 'Safi (12:00)'], $this->options($crawler, '#montee option'), 'Ni Agadir (passée), ni Casablanca (arrivée).');
        self::assertSame(['Casablanca (14:00)'], $this->options($crawler, '#descente option:not([disabled])'), 'Seulement après Safi.');
    }

    public function testUnePortionInverseeEstSignaleeSansPrix(): void
    {
        $this->client->request('GET', $this->url(['montee' => 2, 'descente' => 1]));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.portion-error', 'Choisissez une descente après la montée.');
        self::assertSelectorNotExists('.quote');
    }

    public function testUnePortionTropRempliEstSignalee(): void
    {
        $this->client->request('GET', $this->url(['montee' => 0, 'descente' => 1, 'places' => 4]));

        self::assertSelectorTextSame('.not-enough-seats', 'Plus assez de places sur cette portion.');
    }

    public function testUnTrajetAnnuleAfficheUnBandeauSansChoixDePortion(): void
    {
        $this->trip->setStatus(TripStatus::Cancelled);
        self::getContainer()->get('doctrine')->getManager()->flush();

        $this->client->request('GET', $this->url());

        self::assertSelectorTextSame('.trip-banner', 'Ce trajet a été annulé.');
        self::assertSelectorNotExists('.portion-form');
    }

    public function testUnTrajetPartiAfficheUnBandeauSansChoixDePortion(): void
    {
        static::mockTime('2026-12-02 12:30:00+00:00');

        $this->client->request('GET', $this->url());

        self::assertSelectorTextSame('.trip-banner', 'Ce trajet est déjà parti.');
        self::assertSelectorNotExists('.portion-form');
    }

    public function testUnResultatDeRechercheOuvreLaFicheAvecSaPortion(): void
    {
        $essaouira = CityFactory::find(['name' => 'Essaouira']);
        $casablanca = CityFactory::find(['name' => 'Casablanca']);
        $crawler = $this->client->request('GET', '/recherche?'.http_build_query(['depart' => $essaouira->getId(), 'arrivee' => $casablanca->getId(), 'date' => '2026-12-02', 'places' => 2]));

        $this->client->click($crawler->selectLink('Voir le trajet')->link());

        self::assertSelectorTextSame('.quote strong', 'Essaouira 10:00 → Casablanca 14:00');
        self::assertSelectorTextContains('.quote .price', '2 places');
    }

    public function testUnTrajetInexistantRenvoie404(): void
    {
        $this->client->request('GET', '/trajets/999999');

        self::assertResponseStatusCodeSame(404);
    }

    public function testLeConducteurReconnaitSonTrajet(): void
    {
        $this->client->loginUser($this->driver);

        $this->client->request('GET', $this->url());

        self::assertSelectorTextContains('.own-trip', 'C\'est votre trajet.');
        self::assertSelectorExists(\sprintf('.own-trip a[href="/mes-trajets/%d"]', $this->trip->getId()));
    }

    /**
     * @param array<string, int> $query
     */
    private function url(array $query = []): string
    {
        return '/trajets/'.$this->trip->getId().([] === $query ? '' : '?'.http_build_query($query));
    }

    /**
     * @return list<string>
     */
    private function options(Crawler $crawler, string $selector): array
    {
        return $crawler->filter($selector)->each(static fn (Crawler $option): string => trim($option->text()));
    }
}
