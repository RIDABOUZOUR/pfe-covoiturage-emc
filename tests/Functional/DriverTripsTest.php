<?php

namespace App\Tests\Functional;

use App\Domain\Trip\TripStatus;
use App\Entity\Trip;
use App\Entity\TripSegment;
use App\Entity\User;
use App\Entity\Vehicle;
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
 * US-10 : suivre ses trajets et ses passagers.
 */
final class DriverTripsTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+01:00';

    private KernelBrowser $client;
    private \DateTimeImmutable $now;
    private User $driver;
    private Vehicle $vehicle;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::mockTime(self::NOW);
        $this->now = new \DateTimeImmutable(self::NOW);
        $this->driver = UserFactory::createOne();
        $this->vehicle = VehicleFactory::createOne(['owner' => $this->driver, 'seats' => 4]);
        $this->client->loginUser($this->driver);
    }

    public function testAVenirNeMontreQueMesTrajetsNonTerminesDuPlusProcheAuPlusLointain(): void
    {
        $this->trip(['Agadir', 'Safi'], '+3 days');
        $this->trip(['Rabat', 'Fès'], '+1 day');
        $this->trip(['Tiznit', 'Taroudant'], '-1 hour'); // en cours : arrivée dans 1 heure
        $this->trip(['Tanger', 'Rabat'], '-3 days');
        $this->trip(['Oujda', 'Fès'], '+2 days', TripStatus::Cancelled);
        TripFactory::new()->through([CityFactory::createOne(['name' => 'Meknès']), CityFactory::createOne(['name' => 'Kénitra'])], $this->now->modify('+1 day'))->create();

        $crawler = $this->client->request('GET', '/mes-trajets');

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['Tiznit → Taroudant', 'Rabat → Fès', 'Agadir → Safi'],
            $crawler->filter('.trip strong')->each(static fn ($node): string => $node->text()),
        );
        self::assertSame(['En cours', 'À venir', 'À venir'], $crawler->filter('.trip .trip-state')->each(static fn ($node): string => $node->text()));
    }

    public function testLHistoriqueMontreMesTrajetsPassesEtAnnulesDuPlusRecentAuPlusAncien(): void
    {
        $this->trip(['Tanger', 'Rabat'], '-10 days');
        $this->trip(['Oujda', 'Fès'], '+2 days', TripStatus::Cancelled);
        $this->trip(['Agadir', 'Safi'], '-2 days');
        $this->trip(['Rabat', 'Fès'], '+1 day');

        $crawler = $this->client->request('GET', '/mes-trajets?onglet=historique');

        self::assertSame(
            ['Oujda → Fès', 'Agadir → Safi', 'Tanger → Rabat'],
            $crawler->filter('.trip strong')->each(static fn ($node): string => $node->text()),
        );
        self::assertSame(['Annulé', 'Effectué', 'Effectué'], $crawler->filter('.trip .trip-state')->each(static fn ($node): string => $node->text()));
    }

    public function testLHistoriqueEstPagineParDix(): void
    {
        for ($i = 1; $i <= 11; ++$i) {
            TripFactory::new()
                ->through([CityFactory::createOne(), CityFactory::createOne()], $this->now->modify("-$i days"))
                ->create(['vehicle' => $this->vehicle]);
        }

        $crawler = $this->client->request('GET', '/mes-trajets?onglet=historique');
        self::assertCount(10, $crawler->filter('.trip'));
        self::assertSelectorTextContains('.pagination', 'Page 1 sur 2');

        $crawler = $this->client->request('GET', '/mes-trajets?onglet=historique&page=2');
        self::assertCount(1, $crawler->filter('.trip'));
    }

    public function testUnOngletVideLeDit(): void
    {
        $this->client->request('GET', '/mes-trajets');

        self::assertSelectorTextContains('main', 'Aucun trajet à venir.');
    }

    public function testLaFicheMontreLesPlacesRestantesSurChaqueTroncon(): void
    {
        $trip = $this->trip(['Agadir', 'Essaouira', 'Casablanca'], '+1 day', seats: 3);
        $this->setSeatsBooked($trip, position: 1, seats: 2);

        $this->client->request('GET', \sprintf('/mes-trajets/%d', $trip->getId()));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('[data-segment="0"] .free-seats', '3');
        self::assertSelectorTextSame('[data-segment="1"] .free-seats', '1');
    }

    public function testLaFicheMontreLesPrixParPortionEtLaSectionPassagers(): void
    {
        $trip = $this->trip(['Agadir', 'Essaouira', 'Casablanca'], '+1 day');

        $this->client->request('GET', \sprintf('/mes-trajets/%d', $trip->getId()));

        // TripFactory::through() : 100 DH par tronçon.
        self::assertSelectorTextSame('.trip-prices [data-portion="0-2"]', "200,00\u{00A0}DH");
        self::assertSelectorTextSame('.passengers-empty', 'Aucune réservation pour l\'instant.');
    }

    public function testJeNOuvrePasLaFicheDuTrajetDUnAutre(): void
    {
        $trip = TripFactory::createOne();

        $this->client->request('GET', \sprintf('/mes-trajets/%d', $trip->getId()));

        self::assertResponseStatusCodeSame(403);
    }

    public function testUnVisiteurEstInviteASeConnecter(): void
    {
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', '/mes-trajets');

        self::assertResponseRedirects('/connexion');
    }

    public function testUnAncienConducteurGardeSonHistorique(): void
    {
        $this->trip(['Agadir', 'Safi'], '-5 days');
        $this->vehicle->archive($this->now);
        self::getContainer()->get('doctrine')->getManager()->flush();

        $this->client->request('GET', '/mes-trajets?onglet=historique');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.trips', 'Agadir → Safi');
    }

    /**
     * @param list<string> $cities
     */
    private function trip(array $cities, string $offset, TripStatus $status = TripStatus::Published, int $seats = 3): Trip
    {
        return TripFactory::new()
            ->through(array_map(static fn (string $name) => CityFactory::findOrCreate(['name' => $name]), $cities), $this->now->modify($offset))
            ->create(['vehicle' => $this->vehicle, 'status' => $status, 'totalSeats' => $seats]);
    }

    /** Simule des réservations, qui n'existent qu'à partir d'US-15. */
    private function setSeatsBooked(Trip $trip, int $position, int $seats): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->createQuery(\sprintf('UPDATE %s s SET s.seatsBooked = :seats WHERE s.trip = :trip AND s.position = :position', TripSegment::class))
            ->setParameter('seats', $seats)
            ->setParameter('trip', $trip)
            ->setParameter('position', $position)
            ->execute();
        $em->clear(); // la page relira les tronçons depuis la base
    }
}
