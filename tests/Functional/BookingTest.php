<?php

namespace App\Tests\Functional;

use App\Entity\Trip;
use App\Entity\User;
use App\Repository\BookingRepository;
use App\Tests\Factory\BookingFactory;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-15 : réserver une portion depuis la fiche d'un trajet ; US-16 : message clair sans assez de places ;
 * US-17 : payer par carte (simulé) ; US-19 : un formulaire envoyé deux fois ne crée qu'une réservation.
 */
final class BookingTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+00:00';

    private KernelBrowser $client;
    private User $driver;
    private User $passenger;
    /** Agadir 08:00 → Essaouira 10:00 → Safi 12:00 → Casablanca 14:00, 125 + 95 + 170 DH, 3 places. */
    private Trip $trip;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::mockTime(self::NOW);
        $this->driver = UserFactory::createOne(['firstName' => 'Youssef', 'lastName' => 'Alaoui', 'phone' => '+212600000001']);
        $this->passenger = UserFactory::createOne(['firstName' => 'Salma', 'lastName' => 'Bennani', 'phone' => '+212600000002']);
        $day = new \DateTimeImmutable('2026-12-02 08:00:00+00:00');
        $this->trip = TripFactory::createOne([
            'vehicle' => VehicleFactory::createOne(['owner' => $this->driver, 'seats' => 4, 'plate' => '12345-A-6']),
            'totalSeats' => 3,
            'stops' => [
                [CityFactory::createOne(['name' => 'Agadir']), $day, null],
                [CityFactory::createOne(['name' => 'Essaouira']), $day->modify('+2 hours'), 12_500],
                [CityFactory::createOne(['name' => 'Safi']), $day->modify('+4 hours'), 9_500],
                [CityFactory::createOne(['name' => 'Casablanca']), $day->modify('+6 hours'), 17_000],
            ],
        ]);
        $this->client->loginUser($this->passenger);
    }

    public function testLaFicheMeneAuRecapitulatifDeLaPortionChoisie(): void
    {
        $crawler = $this->client->request('GET', \sprintf('/trajets/%d?montee=1&descente=3&places=2', $this->trip->getId()));

        self::assertSame($this->recapUrl(), $crawler->filter('a.book-link')->attr('href'));
    }

    public function testLeRecapitulatifAfficheLaPortionLesPlacesEtLeTotal(): void
    {
        $this->client->request('GET', $this->recapUrl());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.booking-portion', 'Essaouira 10:00 → Casablanca 14:00');
        self::assertSelectorTextSame('.booking-seats', "2 × 265,00\u{00A0}DH");
        self::assertSelectorTextContains('.booking-total', "530,00\u{00A0}DH");
        self::assertSelectorExists('form.booking-form input[name=cle]');
    }

    public function testUnVisiteurSeConnectePuisRevientAuRecapitulatif(): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $this->recapUrl());
        self::assertResponseRedirects('/connexion');

        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->selectButton('Se connecter')->form([
            '_username' => $this->passenger->getEmail(),
            '_password' => UserFactory::PASSWORD,
        ]));

        // Symfony trie les paramètres de l'adresse mémorisée.
        self::assertResponseRedirects(\sprintf('http://localhost/trajets/%d/reserver?descente=3&montee=1&places=2', $this->trip->getId()));
    }

    public function testConfirmerCreeLaReservationEtAfficheSaReference(): void
    {
        $this->confirm($this->client->request('GET', $this->recapUrl()));

        self::assertResponseStatusCodeSame(303);
        $booking = self::getContainer()->get(BookingRepository::class)->findOneBy([]);
        self::assertNotNull($booking);
        self::assertResponseRedirects('/reservations/'.$booking->getReference());
        // US-31 : l'email de confirmation est mis en file, pas envoyé pendant la requête.
        self::assertQueuedEmailCount(1);
        self::assertEmailAddressContains(self::getMailerMessage() ?? throw new \LogicException('Aucun email.'), 'To', $this->passenger->getEmail());

        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', 'Réservation confirmée.');
        self::assertSelectorTextSame('.booking-reference', $booking->getReference());
        self::assertSelectorTextContains('.booking-total', "530,00\u{00A0}DH");
        // Après la réservation : la plaque et le téléphone du conducteur.
        self::assertSelectorTextContains('.booking-vehicle', '12345-A-6');
        self::assertSelectorTextContains('.booking-driver', '+212600000001');
    }

    /** US-19 */
    public function testUnDoubleEnvoiNeCreeQuUneReservation(): void
    {
        $crawler = $this->client->request('GET', $this->recapUrl());
        $this->confirm($crawler);
        $first = $this->client->getResponse()->headers->get('Location');
        $this->confirm($crawler);

        self::assertResponseRedirects($first);
        self::assertSame(1, self::getContainer()->get(BookingRepository::class)->count([]));
    }

    /** US-16 */
    public function testSansAssezDePlacesUnMessageClairEstAffiche(): void
    {
        $crawler = $this->client->request('GET', $this->recapUrl());
        BookingFactory::createOne(['trip' => $this->trip, 'from' => 2, 'to' => 3, 'seats' => 2]);

        $this->confirm($crawler);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('.booking-error', 'Il ne reste qu\'une place sur cette portion.');
        self::assertSelectorNotExists('form.booking-form');
        self::assertSame(1, self::getContainer()->get(BookingRepository::class)->count([]));
    }

    public function testLeConducteurNePeutPasReserverSonTrajet(): void
    {
        $this->client->loginUser($this->driver);

        $this->client->request('GET', \sprintf('/trajets/%d?montee=1&descente=3', $this->trip->getId()));
        self::assertSelectorNotExists('a.book-link');

        $this->client->request('GET', $this->recapUrl());
        self::assertSelectorTextSame('.booking-error', 'Vous ne pouvez pas réserver votre propre trajet.');
        self::assertSelectorNotExists('form.booking-form');
    }

    public function testUnJetonCsrfInvalideEstRefuse(): void
    {
        $crawler = $this->client->request('GET', $this->recapUrl());

        $this->confirm($crawler, ['_token' => 'invalide']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, self::getContainer()->get(BookingRepository::class)->count([]));
    }

    public function testLaReservationDUnAutrePassagerEstInaccessible(): void
    {
        $booking = BookingFactory::createOne(['trip' => $this->trip]);

        $this->client->request('GET', '/reservations/'.$booking->getReference());

        self::assertResponseStatusCodeSame(403);
    }

    public function testLeConducteurVoitSesPassagers(): void
    {
        BookingFactory::createOne(['trip' => $this->trip, 'passenger' => $this->passenger, 'from' => 1, 'to' => 3, 'seats' => 2]);
        $this->client->loginUser($this->driver);

        $this->client->request('GET', \sprintf('/mes-trajets/%d', $this->trip->getId()));

        self::assertSelectorTextSame('.passenger-name', 'Salma Bennani');
        self::assertSelectorTextSame('.passenger-portion', 'Essaouira → Casablanca');
        self::assertSelectorTextSame('.passenger-seats', '2');
        self::assertSelectorTextSame('.passenger-phone', '+212600000002');
        self::assertSelectorNotExists('.passengers-empty');
    }

    public function testLeBackOfficeListeLesReservations(): void
    {
        $booking = BookingFactory::createOne(['trip' => $this->trip, 'passenger' => $this->passenger, 'from' => 1, 'to' => 3]);
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));

        $this->client->request('GET', '/admin/booking');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $booking->getReference());
        self::assertSelectorTextContains('body', 'Essaouira → Casablanca');
    }

    /** US-17 */
    public function testLeRecapitulatifDemandeLaCarteEtIndiqueLesCartesDeTest(): void
    {
        $this->client->request('GET', $this->recapUrl());

        foreach (['carte_numero' => 'cc-number', 'carte_expiration' => 'cc-exp', 'carte_cvc' => 'cc-csc'] as $field => $autocomplete) {
            self::assertSelectorExists(\sprintf('label[for=%s]', $field));
            self::assertSelectorExists(\sprintf('input#%s[autocomplete=%s]', $field, $autocomplete));
        }
        self::assertSelectorTextContains('.test-cards', '4242 4242 4242 4242');
        self::assertSelectorTextContains('.test-cards', 'se terminant par 0002 est refusée');
        self::assertSelectorTextContains('form.booking-form button', "Payer 530,00\u{00A0}DH et réserver");
    }

    /** US-17 */
    public function testLaReservationPayeeAfficheLaCarteEtLaTransaction(): void
    {
        $this->confirm($this->client->request('GET', $this->recapUrl()), ['carte_numero' => '5555 5555 5555 4444']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.booking-payment', 'Payé par carte •••• 4444, transaction SIM-');
    }

    /** US-17 : paiement refusé, aucune réservation, et le passager peut réessayer. */
    public function testUnPaiementRefuseNeReserveRienEtLaisseReessayer(): void
    {
        $crawler = $this->client->request('GET', $this->recapUrl());

        $this->confirm($crawler, ['carte_numero' => '4000 0000 0000 0002']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('.booking-error', 'Paiement refusé par votre banque : aucune somme n\'a été débitée et aucune place n\'est réservée.');
        self::assertSame(0, self::getContainer()->get(BookingRepository::class)->count([]));
        // Le formulaire reste, avec des champs de carte vides : le numéro ne revient jamais dans la page.
        self::assertSelectorExists('form.booking-form');
        self::assertNull($this->client->getCrawler()->filter('#carte_numero')->attr('value'));
        self::assertStringNotContainsString('4000 0000 0000 0002', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('4000000000000002', (string) $this->client->getResponse()->getContent());

        $this->confirm($this->client->getCrawler());
        self::assertResponseStatusCodeSame(303);
        self::assertSame(1, self::getContainer()->get(BookingRepository::class)->count([]));
    }

    /** US-17 */
    public function testUneCarteExpireeEstRefuseeAvantLaBanque(): void
    {
        $this->confirm($this->client->request('GET', $this->recapUrl()), ['carte_expiration' => '11/26']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('.booking-error', 'Cette carte a expiré.');
    }

    /** US-17 : seuls les 4 derniers chiffres sont conservés. */
    public function testLeNumeroDeCarteNEstPasEnregistre(): void
    {
        $this->confirm($this->client->request('GET', $this->recapUrl()), ['carte_numero' => '5555 5555 5555 4444']);

        $rows = self::getContainer()->get('doctrine')->getConnection()->fetchAllAssociative('SELECT * FROM payment');
        self::assertCount(1, $rows);
        self::assertSame('4444', $rows[0]['card_last4']);
        self::assertStringNotContainsString('5555555555554444', (string) json_encode($rows));
    }

    public function testLeBackOfficeMontreLesPaiementsDUneReservation(): void
    {
        $booking = BookingFactory::createOne(['trip' => $this->trip]);
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));

        $this->client->request('GET', \sprintf('/admin/booking/%d', $booking->getId()));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-payment=charge]', '•••• 4242');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function forbiddenAdminActions(): iterable
    {
        yield 'création' => ['GET', '/admin/booking/new'];
        yield 'modification' => ['GET', '/admin/booking/%d/edit'];
        yield 'suppression' => ['POST', '/admin/booking/%d/delete'];
    }

    #[DataProvider('forbiddenAdminActions')]
    public function testLesReservationsNeSeModifientPasDepuisLeBackOffice(string $method, string $url): void
    {
        $booking = BookingFactory::createOne(['trip' => $this->trip]);
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));

        $this->client->request($method, \sprintf($url, $booking->getId()));

        self::assertResponseStatusCodeSame(403);
    }

    private function recapUrl(): string
    {
        return \sprintf('/trajets/%d/reserver?montee=1&descente=3&places=2', $this->trip->getId());
    }

    /**
     * @param array<string, string> $override
     */
    private function confirm(Crawler $recap, array $override = []): void
    {
        $this->client->submit($recap->filter('form.booking-form')->form([
            'carte_numero' => '4242 4242 4242 4242',
            'carte_expiration' => '12/28',
            'carte_cvc' => '123',
            ...$override,
        ]));
    }
}
