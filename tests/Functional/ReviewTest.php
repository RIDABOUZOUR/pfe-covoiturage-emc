<?php

namespace App\Tests\Functional;

use App\Domain\Booking\BookingStatus;
use App\Domain\Review\ReviewDirection;
use App\Entity\Booking;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\User;
use App\Repository\ReviewRepository;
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
 * US-24 : le passager note le conducteur ; US-25 : le conducteur note ses passagers. La moyenne du conducteur
 * s'affiche sur la recherche et la fiche d'un trajet.
 */
final class ReviewTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private User $driver;
    private User $passenger;
    /** Agadir 08:00 → Essaouira 10:00, le 1er décembre, clos. */
    private Trip $trip;
    private Booking $booking;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::mockTime('2026-12-02 09:00:00+00:00');
        $this->driver = UserFactory::createOne(['firstName' => 'Youssef', 'lastName' => 'Alaoui']);
        $this->passenger = UserFactory::createOne(['firstName' => 'Salma', 'lastName' => 'Bennani']);
        $this->trip = $this->trip($this->driver, '2026-12-01 08:00:00+00:00');
        $this->booking = BookingFactory::createOne(['trip' => $this->trip, 'passenger' => $this->passenger, 'status' => BookingStatus::Completed]);
        $this->client->loginUser($this->passenger);
    }

    public function testLePassagerNoteLeConducteurDepuisSaReservation(): void
    {
        $crawler = $this->client->request('GET', $this->bookingUrl());
        self::assertSelectorTextContains('#review-title', 'Votre avis sur Youssef A.');

        $this->client->submit($crawler->filter('form.review-form')->form(['note' => '4', 'commentaire' => 'Ponctuel et prudent.']));

        self::assertResponseRedirects($this->bookingUrl());
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Merci, votre avis est publié.');
        self::assertSame('4 étoiles sur 5', $crawler->filter('.my-review .stars')->attr('aria-label'));
        self::assertSelectorTextSame('.my-review .review-comment', 'Ponctuel et prudent.');
        self::assertSelectorNotExists('form.review-form');
        $review = self::getContainer()->get(ReviewRepository::class)->findOneFor($this->booking, ReviewDirection::PassengerToDriver);
        self::assertSame($this->driver->getId(), $review?->getTarget()->getId());
    }

    public function testSansNoteLeFormulaireReviensAvecLeMessage(): void
    {
        $this->client->request('POST', $this->bookingUrl().'/avis', [
            '_token' => $this->csrfToken('review-booking-'.$this->booking->getId()),
            'commentaire' => 'Très bien',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.review-error', 'Choisissez une note de 1 à 5 étoiles.');
        self::assertSelectorTextSame('#commentaire', 'Très bien');
    }

    public function testUneReservationNonEffectueeNAPasDeFormulaire(): void
    {
        $this->changeStatus($this->booking, BookingStatus::Confirmed);

        $this->client->request('GET', $this->bookingUrl());

        self::assertSelectorNotExists('form.review-form');
        self::assertSelectorNotExists('.review-panel');
    }

    public function testApresQuatorzeJoursLeDelaiEstPasse(): void
    {
        static::mockTime('2026-12-15 10:00:01+00:00'); // arrivée le 1er à 10:00

        $this->client->request('GET', $this->bookingUrl());

        self::assertSelectorNotExists('form.review-form');
        self::assertSelectorTextContains('.review-closed', 'Le délai de 14 jours pour laisser un avis est passé.');
    }

    public function testOnNeNotePasAuNomDeLaReservationDUnAutre(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('POST', $this->bookingUrl().'/avis', ['note' => 1]);

        self::assertResponseStatusCodeSame(403);
        self::assertNull(self::getContainer()->get(ReviewRepository::class)->findOneFor($this->booking, ReviewDirection::PassengerToDriver));
    }

    public function testSansJetonCsrfAucunAvisNEstPublie(): void
    {
        $this->client->request('POST', $this->bookingUrl().'/avis', ['note' => 5, '_token' => 'faux']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.review-error', 'Le formulaire a expiré');
        self::assertNull(self::getContainer()->get(ReviewRepository::class)->findOneFor($this->booking, ReviewDirection::PassengerToDriver));
    }

    public function testMesReservationsProposeDeLaisserUnAvis(): void
    {
        $crawler = $this->client->request('GET', '/mes-reservations?onglet=historique');
        self::assertSame($this->bookingUrl().'#review-title', $crawler->filter('li.booking a.review-link')->attr('href'));

        $this->review($this->booking, ReviewDirection::PassengerToDriver, 5);
        $crawler = $this->client->request('GET', '/mes-reservations?onglet=historique');
        self::assertCount(0, $crawler->filter('a.review-link'));
    }

    public function testLeConducteurVoitSesPassagersDUnTrajetClosEtLesNote(): void
    {
        $this->client->loginUser($this->driver);

        $crawler = $this->client->request('GET', $this->driverTripUrl());
        $row = $crawler->filter('table.passengers tr[data-booking="'.$this->booking->getReference().'"]');
        self::assertSame('Salma Bennani', $row->filter('.passenger-name')->text());

        $crawler = $this->client->click($row->selectLink('Noter Salma B.')->link());
        self::assertSelectorTextContains('h1', 'Noter Salma B.');
        $this->client->submit($crawler->filter('form.review-form')->form(['note' => '5']));

        self::assertResponseRedirects($this->driverTripUrl());
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Merci, votre avis sur Salma B. est publié.');
        self::assertSame('5 étoiles sur 5', $crawler->filter('tr[data-booking="'.$this->booking->getReference().'"] .passenger-review .stars')->attr('aria-label'));
    }

    public function testLeConducteurDUnAutreTrajetNeNotePasCePassager(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', $this->driverReviewUrl());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $this->driverReviewUrl(), ['note' => 1]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testUneReservationDUnAutreTrajetEstIntrouvable(): void
    {
        $this->client->loginUser($this->driver);
        $other = $this->trip($this->driver, '2026-11-30 08:00:00+00:00');

        $this->client->request('GET', \sprintf('/mes-trajets/%d/passagers/%s/avis', $other->getId(), $this->booking->getReference()));

        self::assertResponseStatusCodeSame(404);
    }

    public function testLaRechercheEtLaFicheAffichentLaMoyenneDuConducteur(): void
    {
        $this->review($this->booking, ReviewDirection::PassengerToDriver, 4);
        $second = BookingFactory::createOne(['trip' => $this->trip, 'status' => BookingStatus::Completed]);
        $this->review($second, ReviewDirection::PassengerToDriver, 5);
        $this->review($this->booking, ReviewDirection::DriverToPassenger, 1); // ne compte pas pour le conducteur
        $upcoming = TripFactory::createOne([
            'vehicle' => VehicleFactory::createOne(['owner' => $this->driver]),
            'stops' => [
                [CityFactory::findOrCreate(['name' => 'Agadir']), new \DateTimeImmutable('2026-12-03 08:00:00+00:00'), null],
                [CityFactory::findOrCreate(['name' => 'Essaouira']), new \DateTimeImmutable('2026-12-03 10:00:00+00:00'), 10_000],
            ],
        ]);

        $this->client->request('GET', '/trajets/'.$upcoming->getId());
        self::assertSelectorTextContains('.driver .rating', '4,5 sur 5 (2 avis)');

        $cities = [CityFactory::find(['name' => 'Agadir']), CityFactory::find(['name' => 'Essaouira'])];
        $crawler = $this->client->request('GET', '/recherche', ['depart' => $cities[0]->getId(), 'arrivee' => $cities[1]->getId(), 'date' => '2026-12-03', 'places' => 1]);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('4,5', $crawler->filter('.search-result .rating')->text());
        self::assertStringContainsString('(2 avis)', $crawler->filter('.search-result .rating')->text());
    }

    public function testUnConducteurSansAvisLeDit(): void
    {
        $this->client->request('GET', '/trajets/'.$this->trip->getId());

        self::assertSelectorTextSame('.driver .rating', 'Pas encore d\'avis');
    }

    public function testLeBackOfficeListeLesAvisSansPouvoirLesModifier(): void
    {
        $this->review($this->booking, ReviewDirection::PassengerToDriver, 4, 'Ponctuel.');
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));

        $this->client->request('GET', '/admin/review');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'Ponctuel.');
        self::assertSelectorTextContains('table', '4/5');

        $this->client->request('GET', '/admin/review/new');
        self::assertResponseStatusCodeSame(403);
    }

    private function trip(User $driver, string $departure): Trip
    {
        return TripFactory::new()
            ->through([CityFactory::findOrCreate(['name' => 'Agadir']), CityFactory::findOrCreate(['name' => 'Essaouira'])], new \DateTimeImmutable($departure))
            ->create(['vehicle' => VehicleFactory::createOne(['owner' => $driver])]);
    }

    private function review(Booking $booking, ReviewDirection $direction, int $rating, ?string $comment = null): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist(new Review($entityManager->find(Booking::class, $booking->getId()) ?? $booking, $direction, $rating, $comment, new \DateTimeImmutable('2026-12-02 08:00:00+00:00')));
        $entityManager->flush();
    }

    private function changeStatus(Booking $booking, BookingStatus $status): void
    {
        $booking->setStatus($status);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    private function csrfToken(string $id): string
    {
        $crawler = $this->client->request('GET', $this->bookingUrl());

        return (string) $crawler->filter('form.review-form input[name=_token]')->attr('value');
    }

    private function bookingUrl(): string
    {
        return '/reservations/'.$this->booking->getReference();
    }

    private function driverTripUrl(): string
    {
        return '/mes-trajets/'.$this->trip->getId();
    }

    private function driverReviewUrl(): string
    {
        return \sprintf('/mes-trajets/%d/passagers/%s/avis', $this->trip->getId(), $this->booking->getReference());
    }
}
