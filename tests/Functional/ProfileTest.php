<?php

namespace App\Tests\Functional;

use App\Domain\Booking\BookingStatus;
use App\Domain\Review\ReviewDirection;
use App\Domain\Trip\TripStatus;
use App\Entity\Booking;
use App\Entity\Review;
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
 * US-26 : le profil public d'un membre, ouvert aux visiteurs, sans email ni téléphone.
 */
final class ProfileTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+00:00';

    private KernelBrowser $client;
    private User $youssef;
    private User $salma;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::mockTime(self::NOW);
        $this->youssef = UserFactory::createOne(['firstName' => 'Youssef', 'lastName' => 'Alaoui', 'email' => 'youssef@example.test', 'phone' => '+212600000001', 'createdAt' => new \DateTimeImmutable('2026-11-15 10:00:00+00:00')]);
        $this->salma = UserFactory::createOne(['firstName' => 'Salma', 'lastName' => 'Bennani', 'email' => 'salma@example.test', 'phone' => '+212600000002']);
    }

    public function testUnVisiteurVoitLesNotesLesTrajetsEtLesAnnulations(): void
    {
        $trip = $this->trip($this->youssef, '-2 days', TripStatus::Completed);
        $booking = BookingFactory::createOne(['trip' => $trip, 'passenger' => $this->salma, 'status' => BookingStatus::Completed]);
        $this->review($booking, ReviewDirection::PassengerToDriver, 4, 'Ponctuel.');
        $this->trip($this->youssef, '+3 days', TripStatus::Cancelled);

        $crawler = $this->client->request('GET', '/membres/'.$this->youssef->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Youssef A.');
        self::assertSelectorTextContains('.profile-header', 'Membre depuis novembre 2026');
        self::assertSelectorExists('.profile-driver-badge');
        self::assertStringContainsString('4,0', $crawler->filter('.profile-driver-rating')->text());
        self::assertStringContainsString('(1 avis)', $crawler->filter('.profile-driver-rating')->text());
        self::assertSelectorTextSame('.profile-passenger-rating', "Pas encore d'avis");
        self::assertSelectorTextSame('.profile-trips', '1 comme conducteur · 0 comme passager');
        self::assertSelectorTextSame('.profile-cancelled', '1 comme conducteur');
    }

    public function testLesAvisRecusVontDuPlusRecentAuPlusAncienAvecLAuteurEtLeRole(): void
    {
        $older = BookingFactory::createOne(['trip' => $this->trip($this->youssef, '-5 days', TripStatus::Completed), 'passenger' => $this->salma, 'status' => BookingStatus::Completed]);
        $this->review($older, ReviewDirection::PassengerToDriver, 3, 'Un peu en retard.', '-4 days');
        $asPassenger = BookingFactory::createOne(['trip' => $this->trip($this->salma, '-2 days', TripStatus::Completed), 'passenger' => $this->youssef, 'status' => BookingStatus::Completed]);
        $this->review($asPassenger, ReviewDirection::DriverToPassenger, 5, 'Passager agréable.', '-1 day');

        $crawler = $this->client->request('GET', '/membres/'.$this->youssef->getId());

        $reviews = $crawler->filter('.received-review');
        self::assertCount(2, $reviews);
        self::assertSame('Passager agréable.', $reviews->eq(0)->filter('.review-comment')->text());
        self::assertSame('En tant que passager', $reviews->eq(0)->filter('.received-review-role')->text());
        self::assertSame('En tant que conducteur', $reviews->eq(1)->filter('.received-review-role')->text());
        self::assertSame('/membres/'.$this->salma->getId(), $reviews->eq(0)->filter('.received-review-meta a')->attr('href'));
        self::assertSame('Salma B.', $reviews->eq(0)->filter('.received-review-meta a')->text());
    }

    public function testLaPageNeMontreNiEmailNiTelephoneNiNomComplet(): void
    {
        $booking = BookingFactory::createOne(['trip' => $this->trip($this->youssef, '-2 days', TripStatus::Completed), 'passenger' => $this->salma, 'status' => BookingStatus::Completed]);
        $this->review($booking, ReviewDirection::PassengerToDriver, 4);

        foreach ([null, $this->youssef, UserFactory::createOne(['roles' => ['ROLE_ADMIN']])] as $viewer) {
            null === $viewer ? $this->client->getCookieJar()->clear() : $this->client->loginUser($viewer);
            $this->client->request('GET', '/membres/'.$this->youssef->getId());
            $main = $this->client->getCrawler()->filter('main')->html();

            foreach (['youssef@example.test', '+212600000001', '600000001', 'Alaoui', 'salma@example.test', '+212600000002', 'Bennani'] as $private) {
                self::assertStringNotContainsString($private, $main, \sprintf('« %s » apparaît sur le profil.', $private));
            }
        }
    }

    public function testUnMembreSansAvisLeDit(): void
    {
        $this->client->request('GET', '/membres/'.$this->salma->getId());

        self::assertSelectorTextContains('main', "Pas encore d'avis reçu.");
        self::assertSelectorNotExists('.profile-driver-badge');
    }

    public function testUnMembreInconnuDonneUne404(): void
    {
        $this->client->request('GET', '/membres/999999');

        self::assertResponseStatusCodeSame(404);
    }

    public function testLesAvisSontPaginesParDix(): void
    {
        for ($i = 1; $i <= 11; ++$i) {
            $booking = BookingFactory::createOne(['trip' => $this->trip($this->youssef, "-{$i} days", TripStatus::Completed), 'status' => BookingStatus::Completed]);
            $this->review($booking, ReviewDirection::PassengerToDriver, 4, null, "-{$i} hours");
        }

        $crawler = $this->client->request('GET', '/membres/'.$this->youssef->getId());
        self::assertCount(10, $crawler->filter('.received-review'));
        self::assertSelectorTextContains('.pagination', 'Page 1 sur 2');

        $crawler = $this->client->request('GET', '/membres/'.$this->youssef->getId().'?page=2');
        self::assertCount(1, $crawler->filter('.received-review'));
    }

    public function testLeNomDuConducteurSurLaFicheDUnTrajetMeneASonProfil(): void
    {
        $trip = $this->trip($this->youssef, '+1 day');

        $crawler = $this->client->request('GET', '/trajets/'.$trip->getId());

        self::assertSame('/membres/'.$this->youssef->getId(), $crawler->filter('dd.driver a')->attr('href'));
    }

    public function testLeMenuMeneASonProfilPublic(): void
    {
        $this->client->loginUser($this->salma);

        $crawler = $this->client->request('GET', '/membres/'.$this->salma->getId());

        $chip = $crawler->filter('header a.user-chip');
        self::assertSame('/membres/'.$this->salma->getId(), $chip->attr('href'));
        self::assertSame('page', $chip->attr('aria-current'));
    }

    private function trip(User $driver, string $offset, TripStatus $status = TripStatus::Published): Trip
    {
        return TripFactory::new()
            ->through([CityFactory::findOrCreate(['name' => 'Agadir']), CityFactory::findOrCreate(['name' => 'Essaouira'])], new \DateTimeImmutable(self::NOW)->modify($offset))
            ->create(['vehicle' => VehicleFactory::createOne(['owner' => $driver]), 'status' => $status]);
    }

    private function review(Booking $booking, ReviewDirection $direction, int $rating, ?string $comment = null, string $when = '-1 hour'): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist(new Review($booking, $direction, $rating, $comment, new \DateTimeImmutable(self::NOW)->modify($when)));
        $entityManager->flush();
    }
}
