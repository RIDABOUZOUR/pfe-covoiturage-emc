<?php

namespace App\Tests\Functional;

use App\Domain\Booking\BookingStatus;
use App\Domain\Trip\CompleteTrips;
use App\Domain\Trip\TripStatus;
use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\User;
use App\Tests\Factory\BookingFactory;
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
 * US-21 : le passager suit ses réservations, à venir et passées, avec leur état et leur remboursement ;
 * US-23 : une réservation close reste « Effectuée ».
 */
final class MyBookingsTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+00:00';

    private KernelBrowser $client;
    private User $passenger;
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::mockTime(self::NOW);
        $this->now = new \DateTimeImmutable(self::NOW);
        $this->passenger = UserFactory::createOne(['firstName' => 'Salma', 'lastName' => 'Bennani']);
        $this->client->loginUser($this->passenger);
    }

    public function testAVenirMontreLaPortionLesPlacesLePrixPayeEtLEtat(): void
    {
        // Agadir → Essaouira 125 DH → Safi 95 DH → Casablanca 170 DH ; je réserve Essaouira → Casablanca, 2 places.
        $booking = BookingFactory::createOne(['trip' => $this->trip(['Agadir', 'Essaouira', 'Safi', 'Casablanca'], '+1 day'), 'passenger' => $this->passenger, 'from' => 1, 'to' => 3, 'seats' => 2]);

        $crawler = $this->client->request('GET', '/mes-reservations');

        self::assertResponseIsSuccessful();
        $row = $crawler->filter('li.booking');
        self::assertCount(1, $row);
        self::assertStringContainsString('Essaouira', $row->filter('.trip-row-link')->text());
        self::assertStringContainsString('Casablanca', $row->filter('.trip-row-link')->text());
        self::assertStringNotContainsString('Agadir', $row->filter('.trip-row-link')->text());
        self::assertSame('2 places', $row->filter('.booking-seats')->text());
        self::assertSame("530,00\u{00A0}DH payé", $row->filter('.booking-price')->text());
        self::assertSame('Confirmée', $row->filter('.booking-state')->text());
        self::assertSame('/reservations/'.$booking->getReference(), $row->filter('.trip-row-link')->attr('href'));
    }

    public function testLHistoriqueMontreLesAnnulationsAvecLeurRemboursementEtLesTrajetsEffectues(): void
    {
        $cancelled = BookingFactory::createOne(['trip' => $this->trip(['Tanger', 'Rabat'], '+2 days'), 'passenger' => $this->passenger]);
        $this->cancelByDriver($cancelled);
        BookingFactory::createOne(['trip' => $this->trip(['Oujda', 'Fès'], '-3 days'), 'passenger' => $this->passenger]);

        $crawler = $this->client->request('GET', '/mes-reservations?onglet=historique');

        self::assertResponseIsSuccessful();
        self::assertSame(['Annulée par le conducteur', 'Effectuée'], $crawler->filter('.booking-state')->each(static fn ($n): string => $n->text()));
        self::assertSame("Remboursé {$this->dh($cancelled->getTotalPriceCents())}", $crawler->filter('.booking-refund')->text());
        self::assertCount(1, $crawler->filter('.booking-refund'));
        self::assertCount(0, $this->client->request('GET', '/mes-reservations')->filter('li.booking'));
    }

    public function testApresLaClotureAutomatiqueLaReservationResteEffectueeDansLHistorique(): void
    {
        $trip = $this->trip(['Oujda', 'Fès'], '-1 day');
        BookingFactory::createOne(['trip' => $trip, 'passenger' => $this->passenger]);
        self::getContainer()->get(CompleteTrips::class)();

        $crawler = $this->client->request('GET', '/mes-reservations?onglet=historique');

        self::assertSame(['Effectuée'], $crawler->filter('.booking-state')->each(static fn ($n): string => $n->text()));
        self::assertSame(TripStatus::Completed, $this->reloadedStatus($trip));
    }

    public function testUnOngletVideLeDitEtProposeDeChercherUnTrajet(): void
    {
        $crawler = $this->client->request('GET', '/mes-reservations');
        self::assertSelectorTextContains('main', 'Aucune réservation à venir.');
        self::assertSame('/recherche', parse_url((string) $crawler->selectLink('Rechercher un trajet')->attr('href'), \PHP_URL_PATH));

        $this->client->request('GET', '/mes-reservations?onglet=historique');
        self::assertSelectorTextContains('main', 'Aucune réservation dans votre historique.');
    }

    public function testLHistoriqueEstPagineParDix(): void
    {
        for ($i = 1; $i <= 11; ++$i) {
            BookingFactory::createOne(['passenger' => $this->passenger, 'trip' => TripFactory::new()
                ->through([CityFactory::createOne(), CityFactory::createOne()], $this->now->modify("-$i days"))
                ->create()]);
        }

        $crawler = $this->client->request('GET', '/mes-reservations?onglet=historique');
        self::assertCount(10, $crawler->filter('li.booking'));
        self::assertSelectorTextContains('.pagination', 'Page 1 sur 2');

        $crawler = $this->client->request('GET', '/mes-reservations?onglet=historique&page=2');
        self::assertCount(1, $crawler->filter('li.booking'));
        self::assertSelectorTextContains('.pagination', 'Page 2 sur 2');
    }

    public function testUnVisiteurEstInviteASeConnecter(): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/mes-reservations');

        self::assertResponseRedirects('/connexion');
    }

    public function testLeMenuMeneAMesReservationsMemeSansEtreConducteur(): void
    {
        $crawler = $this->client->request('GET', '/mes-reservations');

        $link = $crawler->filter('header a[href="/mes-reservations"]');
        self::assertCount(1, $link);
        self::assertSame('page', $link->attr('aria-current'));
    }

    public function testUneReservationPayeeApparaitDansAVenir(): void
    {
        $trip = $this->trip(['Agadir', 'Essaouira'], '+1 day');

        $crawler = $this->client->request('GET', \sprintf('/trajets/%d/reserver?montee=0&descente=1&places=1', $trip->getId()));
        $this->client->submit($crawler->filter('form.booking-form')->form([
            'carte_numero' => '4242 4242 4242 4242',
            'carte_expiration' => '12/28',
            'carte_cvc' => '123',
        ]));
        $crawler = $this->client->followRedirect();
        self::assertSame('Confirmée', $crawler->filter('.booking-status')->text());
        self::assertSame('/mes-reservations', $crawler->filter('a.back-link')->attr('href'));

        $crawler = $this->client->request('GET', '/mes-reservations');
        self::assertCount(1, $crawler->filter('li.booking'));
        self::assertSame('Confirmée', $crawler->filter('.booking-state')->text());
    }

    /**
     * @param list<string> $cities une étape toutes les 2 h ; 125, 95 puis 170 DH par tronçon
     */
    private function trip(array $cities, string $offset): Trip
    {
        $day = $this->now->modify($offset);
        $prices = [null, 12_500, 9_500, 17_000];
        $stops = [];
        foreach ($cities as $i => $name) {
            $stops[] = [CityFactory::findOrCreate(['name' => $name]), $day->modify(\sprintf('+%d hours', 2 * $i)), $prices[$i] ?? 10_000];
        }

        return TripFactory::createOne([
            'vehicle' => VehicleFactory::createOne(['seats' => 4]),
            'totalSeats' => 3,
            'stops' => $stops,
        ]);
    }

    private function reloadedStatus(Trip $trip): TripStatus
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->find(Trip::class, $trip->getId())?->getStatus() ?? throw new \LogicException('Trajet introuvable.');
    }

    private function cancelByDriver(Booking $booking): void
    {
        $booking->setStatus(BookingStatus::CancelledByDriver);
        $booking->recordCancellation($this->now, $booking->getTotalPriceCents());
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    private function dh(int $cents): string
    {
        return number_format($cents / 100, 2, ',', "\u{202F}")."\u{00A0}DH";
    }
}
