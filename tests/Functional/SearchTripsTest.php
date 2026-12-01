<?php

namespace App\Tests\Functional;

use App\Entity\City;
use App\Entity\Trip;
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
 * US-13 : rechercher un trajet depuis l'accueil, connecté ou non.
 */
final class SearchTripsTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+00:00';

    private KernelBrowser $client;
    private City $agadir;
    private City $essaouira;
    private City $casablanca;
    private Trip $trip;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::mockTime(self::NOW);
        $this->agadir = CityFactory::createOne(['name' => 'Agadir']);
        $this->essaouira = CityFactory::createOne(['name' => 'Essaouira']);
        $this->casablanca = CityFactory::createOne(['name' => 'Casablanca']);
        // Agadir 08:00 → Essaouira 10:00 → Casablanca 12:00 le 2 décembre, 100 DH le tronçon, 3 places.
        $this->trip = TripFactory::new()
            ->through([$this->agadir, $this->essaouira, $this->casablanca], new \DateTimeImmutable('2026-12-02 08:00:00+00:00'))
            ->create(['vehicle' => VehicleFactory::createOne(['owner' => UserFactory::createOne(['firstName' => 'Youssef', 'lastName' => 'Alaoui'])])]);
    }

    public function testLeFormulaireDeLAccueilMeneAuxResultats(): void
    {
        $crawler = $this->client->request('GET', '/');

        // submit() garde la méthode GET du formulaire ; submitForm() enverrait un POST.
        $this->client->submit($crawler->selectButton('Rechercher')->form([
            'depart' => (string) $this->essaouira->getId(),
            'arrivee' => (string) $this->casablanca->getId(),
            'date' => '2026-12-02',
            'places' => '2',
        ]));

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('/recherche?', (string) $this->client->getRequest()->getRequestUri());
        self::assertSelectorTextContains('h2#results', 'Essaouira → Casablanca, le mercredi 2 décembre 2026');
        $result = \sprintf('.search-result[data-trip="%d"]', $this->trip->getId());
        self::assertSelectorTextSame($result.' .portion', 'Essaouira 10:00 → Casablanca 12:00');
        self::assertSelectorTextSame($result.' .itinerary', 'Agadir → Essaouira → Casablanca');
        self::assertSelectorTextSame($result.' .price', "100,00\u{00A0}DH par place · 200,00\u{00A0}DH pour 2 places");
        self::assertSelectorTextSame($result.' .free-seats', '3 places restantes');
        self::assertSelectorTextSame($result.' .driver', 'avec Youssef A. · Pas encore d\'avis');
    }

    public function testUnVisiteurPeutChercherSansCompte(): void
    {
        $this->client->request('GET', $this->url($this->agadir, $this->casablanca, '2026-12-02'));

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '.search-result');
    }

    public function testLeFormulaireResteRempliAvecLaRecherche(): void
    {
        $crawler = $this->client->request('GET', $this->url($this->agadir, $this->casablanca, '2026-12-02', 3));

        $form = $crawler->selectButton('Rechercher')->form();
        self::assertSame((string) $this->agadir->getId(), $form['depart']->getValue());
        self::assertSame('2026-12-02', $form['date']->getValue());
        self::assertSame('3', $form['places']->getValue());
    }

    public function testDeuxVillesIdentiquesSontSignalees(): void
    {
        $this->client->request('GET', $this->url($this->agadir, $this->agadir, '2026-12-02'));

        self::assertResponseIsUnprocessable();
        self::assertSelectorTextContains('form.search-form', 'Choisissez deux villes différentes.');
        self::assertSelectorNotExists('#results');
    }

    public function testUneDatePasseeEstSignalee(): void
    {
        $this->client->request('GET', $this->url($this->agadir, $this->casablanca, '2026-11-30'));

        self::assertResponseIsUnprocessable();
        self::assertSelectorTextContains('form.search-form', 'Choisissez aujourd\'hui ou un jour à venir.');
    }

    public function testSansResultatOnProposeLeProchainJourDisponible(): void
    {
        $this->client->request('GET', $this->url($this->agadir, $this->casablanca, '2026-12-01', 2));

        self::assertSelectorTextSame('.no-result', 'Aucun trajet ce jour-là.');
        self::assertSelectorTextContains('.next-boarding a', 'le mercredi 2 décembre 2026');
        $link = $this->client->getCrawler()->filter('.next-boarding a')->attr('href');
        self::assertSame($this->url($this->agadir, $this->casablanca, '2026-12-02', 2), $link);

        $this->client->request('GET', (string) $link);
        self::assertSelectorCount(1, '.search-result');
    }

    public function testLaPageSansParametresAfficheSeulementLeFormulaire(): void
    {
        $this->client->request('GET', '/recherche');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form.search-form');
        self::assertSelectorNotExists('#results');
        self::assertSelectorNotExists('form.search-form li');
    }

    private function url(City $from, City $to, string $date, int $seats = 1): string
    {
        return '/recherche?'.http_build_query(['depart' => $from->getId(), 'arrivee' => $to->getId(), 'date' => $date, 'places' => $seats]);
    }
}
