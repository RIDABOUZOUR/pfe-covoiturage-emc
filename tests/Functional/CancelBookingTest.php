<?php

namespace App\Tests\Functional;

use App\Domain\Booking\BookingStatus;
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
 * US-22 : le passager annule sa réservation après avoir vu le montant exact qui lui sera remboursé.
 */
final class CancelBookingTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private User $driver;
    private User $passenger;
    /** Agadir 08:00 → Essaouira 10:00 → Casablanca 14:00 le 3 décembre, 125 + 265 DH, 3 places. */
    private Trip $trip;
    /** Essaouira → Casablanca, 2 places, 530 DH. */
    private Booking $booking;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::mockTime('2026-12-01 10:00:00+00:00');
        $this->driver = UserFactory::createOne();
        $this->passenger = UserFactory::createOne();
        $day = new \DateTimeImmutable('2026-12-03 08:00:00+00:00');
        $this->trip = TripFactory::createOne([
            'vehicle' => VehicleFactory::createOne(['owner' => $this->driver, 'seats' => 4]),
            'totalSeats' => 3,
            'stops' => [
                [CityFactory::createOne(['name' => 'Agadir']), $day, null],
                [CityFactory::createOne(['name' => 'Essaouira']), $day->modify('+2 hours'), 12_500],
                [CityFactory::createOne(['name' => 'Casablanca']), $day->modify('+6 hours'), 26_500],
            ],
        ]);
        $this->booking = BookingFactory::createOne(['trip' => $this->trip, 'passenger' => $this->passenger, 'from' => 1, 'to' => 2, 'seats' => 2]);
        $this->client->loginUser($this->passenger);
    }

    public function testLaReservationMeneALAnnulationAvecLeMontantDuJour(): void
    {
        $crawler = $this->client->request('GET', $this->showUrl());

        self::assertSame($this->cancelUrl(), $crawler->filter('a.cancel-booking-link')->attr('href'));
        self::assertSelectorTextContains('.cancel-booking-help', "100 %, soit 530,00\u{00A0}DH");
    }

    public function testLaPageMontreLeMontantExactEtLeBareme(): void
    {
        static::mockTime('2026-12-03 06:00:00+00:00'); // 4 h avant la montée

        $crawler = $this->client->request('GET', $this->cancelUrl());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.refund-amount strong', "265,00\u{00A0}DH");
        self::assertSelectorTextContains('.refund-amount small', "50 % des 530,00\u{00A0}DH payés, votre montée est dans 4 h");
        self::assertSame('de 2 h à moins de 24 h', $crawler->filter('.refund-tiers tr.is-current th')->text());
        self::assertSame('26500', $crawler->filter('input[name=montant]')->attr('value'));
    }

    public function testConfirmerAnnuleRembourseEtRangeLaReservationDansLHistorique(): void
    {
        $this->confirm();

        self::assertResponseRedirects($this->showUrl());
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.flash, [role=status], .notice', "Réservation annulée. 530,00\u{00A0}DH vous seront remboursés sur la carte •••• 4242.");
        self::assertSame('Annulée par vous', $crawler->filter('.booking-status')->text());
        self::assertCount(0, $crawler->filter('a.cancel-booking-link'));

        $crawler = $this->client->request('GET', '/mes-reservations?onglet=historique');
        self::assertSame('Annulée par vous', $crawler->filter('.booking-state')->text());
        self::assertSame("Remboursé 530,00\u{00A0}DH", $crawler->filter('.booking-refund')->text());
        self::assertSame([0, 0], array_map(static fn ($s): int => $s->getSeatsBooked(), $this->reloadedTrip()->getSegments()));
    }

    public function testMoinsDe2HAvantLaMonteeLeMessageDitQuIlNYAPasDeRemboursement(): void
    {
        static::mockTime('2026-12-03 08:30:00+00:00');

        $this->confirm();

        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Réservation annulée. Aucun remboursement');
    }

    public function testUnMontantPerimeReafficheLaPageAvecLeNouveauMontant(): void
    {
        $crawler = $this->client->request('GET', $this->cancelUrl());
        static::mockTime('2026-12-02 10:00:01+00:00'); // le seuil des 24 h est franchi pendant que la page est ouverte

        $this->client->submit($crawler->filter('form.cancel-booking-form')->form());

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.cancel-error', 'Le montant remboursé a changé');
        self::assertSelectorTextSame('.refund-amount strong', "265,00\u{00A0}DH");
        self::assertSame(BookingStatus::Confirmed, $this->reloadedBooking()->getStatus());
    }

    public function testUneReservationAnnuleeOuPasseeNeProposePlusDAnnuler(): void
    {
        $this->confirm();
        $this->client->request('GET', $this->cancelUrl());
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.cancel-error', 'déjà annulée');
        self::assertSelectorNotExists('form.cancel-booking-form');

        $other = BookingFactory::createOne(['trip' => $this->trip, 'passenger' => $this->passenger, 'from' => 0, 'to' => 1]);
        static::mockTime('2026-12-03 08:00:00+00:00');
        $crawler = $this->client->request('GET', '/reservations/'.$other->getReference());
        self::assertCount(0, $crawler->filter('a.cancel-booking-link'));
        $this->client->request('GET', '/reservations/'.$other->getReference().'/annuler');
        self::assertSelectorTextContains('.cancel-error', 'montée est déjà passée');
    }

    public function testLeConducteurNAnnulePasLaReservationDUnPassager(): void
    {
        $this->client->loginUser($this->driver);

        $this->client->request('GET', $this->cancelUrl());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $this->cancelUrl(), ['montant' => 53_000]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testSansJetonCsrfRienNEstAnnule(): void
    {
        $this->client->request('POST', $this->cancelUrl(), ['montant' => 53_000, '_token' => 'faux']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.cancel-error', 'Le formulaire a expiré');
        self::assertSame(BookingStatus::Confirmed, $this->reloadedBooking()->getStatus());
    }

    public function testUnVisiteurEstInviteASeConnecter(): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $this->cancelUrl());

        self::assertResponseRedirects('/connexion');
    }

    private function confirm(): void
    {
        $crawler = $this->client->request('GET', $this->cancelUrl());
        $this->client->submit($crawler->filter('form.cancel-booking-form')->form());
    }

    private function showUrl(): string
    {
        return '/reservations/'.$this->booking->getReference();
    }

    private function cancelUrl(): string
    {
        return $this->showUrl().'/annuler';
    }

    private function reloadedBooking(): Booking
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $booking = $em->find(Booking::class, $this->booking->getId());
        self::assertNotNull($booking);

        return $booking;
    }

    private function reloadedTrip(): Trip
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $trip = $em->find(Trip::class, $this->trip->getId());
        self::assertNotNull($trip);

        return $trip;
    }
}
