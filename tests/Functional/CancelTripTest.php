<?php

namespace App\Tests\Functional;

use App\Domain\Trip\TripStatus;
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
 * US-12 : annuler un trajet depuis l'espace conducteur.
 */
final class CancelTripTest extends WebTestCase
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
        $this->driver = UserFactory::createOne();
        $vehicle = VehicleFactory::createOne(['owner' => $this->driver]);
        $this->trip = TripFactory::new()
            ->through([CityFactory::createOne(['name' => 'Agadir']), CityFactory::createOne(['name' => 'Casablanca'])], new \DateTimeImmutable('2026-12-02 08:00:00+00:00'))
            ->create(['vehicle' => $vehicle]);
        // Une annulation passée : le compteur passera de 1 à 2.
        TripFactory::new()
            ->through([CityFactory::createOne(['name' => 'Rabat']), CityFactory::createOne(['name' => 'Fès'])], new \DateTimeImmutable('2026-12-03 08:00:00+00:00'))
            ->create(['vehicle' => $vehicle, 'status' => TripStatus::Cancelled]);
        $this->client->loginUser($this->driver);
    }

    public function testLaFicheProposeDAnnulerLeTrajet(): void
    {
        $this->client->request('GET', $this->showUrl());

        self::assertSelectorExists(\sprintf('a[href="%s"]', $this->cancelUrl()));
    }

    public function testLaConfirmationRappelleLesConsequences(): void
    {
        BookingFactory::createOne(['trip' => $this->trip, 'seats' => 2]);
        BookingFactory::createOne(['trip' => $this->trip]);

        $this->client->request('GET', $this->cancelUrl());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cancel-bookings', 'Les 2 réservations (3 places) seront annulées et remboursées à 100 %');
        self::assertSelectorTextContains('.cancel-consequences', 'disparaîtra des recherches');
        self::assertSelectorTextContains('.cancel-consequences', 'Vous aurez 2 trajets annulés, affichés sur votre profil public.');
    }

    public function testSansReservationRienNEstARembourser(): void
    {
        $this->client->request('GET', $this->cancelUrl());

        self::assertSelectorTextSame('.cancel-bookings', 'Aucune réservation à rembourser.');
    }

    public function testPourUnePremiereAnnulationLeTexteEstAuSingulier(): void
    {
        $this->client->loginUser($newDriver = UserFactory::createOne());
        $trip = TripFactory::createOne(['vehicle' => VehicleFactory::createOne(['owner' => $newDriver])]);

        $this->client->request('GET', '/mes-trajets/'.$trip->getId().'/annuler');

        self::assertSelectorTextContains('.cancel-consequences', 'Vous aurez 1 trajet annulé, affiché sur votre profil public.');
    }

    public function testLAnnulationRameneALaFicheAvecLeMotif(): void
    {
        $this->client->request('GET', $this->cancelUrl());

        $this->client->submitForm('Annuler le trajet', ['cancel_trip[reason]' => 'Voiture en panne.']);

        self::assertResponseRedirects($this->showUrl());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', 'Trajet annulé : les passagers seront prévenus et remboursés.');
        self::assertSelectorTextSame('.trip-state', 'Annulé');
        self::assertSelectorTextContains('.trip-cancelled', 'Annulé le 1 décembre 2026 à 10:00 · motif : Voiture en panne.');
        self::assertSelectorNotExists('.trip-actions');
    }

    public function testLeTrajetAnnuleNEstPlusListeALAccueil(): void
    {
        $row = \sprintf('.trip[data-trip="%d"]', $this->trip->getId());
        $this->client->request('GET', '/');
        self::assertSelectorExists($row);

        $this->client->request('GET', $this->cancelUrl());
        $this->client->submitForm('Annuler le trajet');

        $this->client->request('GET', '/');
        self::assertSelectorNotExists($row);
    }

    public function testMesTrajetsAfficheLeNombreDAnnulations(): void
    {
        $this->client->request('GET', '/mes-trajets');

        self::assertSelectorTextSame('.cancelled-count', 'Trajets annulés : 1');
    }

    public function testUnMotifTropLongEstSignaleSansAnnuler(): void
    {
        $this->client->request('GET', $this->cancelUrl());

        $this->client->submitForm('Annuler le trajet', ['cancel_trip[reason]' => str_repeat('a', 301)]);

        self::assertResponseIsUnprocessable();
        self::assertSelectorTextContains('form[name=cancel_trip]', 'Le motif fait au plus 300 caractères.');
    }

    public function testOnNAnnulePasLeTrajetDUnAutre(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', $this->cancelUrl());

        self::assertResponseStatusCodeSame(403);
    }

    public function testOnNAnnulePlusUnTrajetParti(): void
    {
        static::mockTime('2026-12-02 08:30:00+00:00');

        $this->client->request('GET', $this->showUrl());
        self::assertSelectorNotExists(\sprintf('a[href="%s"]', $this->cancelUrl()));

        $this->client->request('GET', $this->cancelUrl());
        self::assertResponseStatusCodeSame(403);
    }

    public function testLEncadreDUnTrajetReserveMeneALAnnulation(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->createQuery('UPDATE App\Entity\TripSegment s SET s.seatsBooked = 1 WHERE s.trip = :trip')
            ->setParameter('trip', $this->trip->getId())
            ->execute();
        $em->clear();

        $this->client->request('GET', $this->showUrl().'/modifier');

        self::assertSelectorExists(\sprintf('.trip-locked a[href="%s"]', $this->cancelUrl()));
    }

    private function showUrl(): string
    {
        return '/mes-trajets/'.$this->trip->getId();
    }

    private function cancelUrl(): string
    {
        return $this->showUrl().'/annuler';
    }
}
