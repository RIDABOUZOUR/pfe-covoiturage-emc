<?php

namespace App\Tests\Functional;

use App\Domain\Booking\BookingRequest;
use App\Domain\Booking\BookTrip;
use App\Domain\Payment\CardDetails;
use App\Entity\Booking;
use App\Entity\User;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-32 : le passager télécharge sa facture depuis sa réservation ; personne d'autre ne peut l'ouvrir, sauf
 * l'administrateur.
 */
final class InvoiceDownloadTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+00:00';

    private KernelBrowser $client;
    private User $passenger;
    private Booking $booking;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::mockTime(self::NOW);
        $driver = UserFactory::createOne();
        $this->passenger = UserFactory::createOne();
        $trip = TripFactory::new()->through([
            CityFactory::createOne(['name' => 'Agadir']),
            CityFactory::createOne(['name' => 'Essaouira']),
        ], new \DateTimeImmutable('2026-12-03 08:00:00+00:00'))->create(['vehicle' => VehicleFactory::createOne(['owner' => $driver, 'seats' => 4])]);
        $this->booking = self::getContainer()->get(BookTrip::class)(
            $this->passenger,
            new BookingRequest($trip, 0, 1, 1, Uuid::v4()->toRfc4122(), CardDetails::fromInput('4242 4242 4242 4242', '12/28', '123', new \DateTimeImmutable(self::NOW))),
        );
    }

    public function testLePassagerVoitLeLienEtTelechargeSaFacture(): void
    {
        $this->client->loginUser($this->passenger);

        $crawler = $this->client->request('GET', '/reservations/'.$this->booking->getReference());
        $link = $crawler->filter('.booking-invoices a');
        self::assertCount(1, $link);
        self::assertSame('/factures/FA-2026-000001.pdf', $link->attr('href'));
        self::assertStringContainsString('Télécharger la facture FA-2026-000001', $link->text());

        $this->client->request('GET', '/factures/FA-2026-000001.pdf');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringContainsString('FA-2026-000001.pdf', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringStartsWith('%PDF', (string) $this->client->getResponse()->getContent());
    }

    public function testUnAutreUtilisateurNOuvrePasLaFacture(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/factures/FA-2026-000001.pdf');

        self::assertResponseStatusCodeSame(403);
    }

    public function testUnVisiteurEstInviteASeConnecter(): void
    {
        $this->client->request('GET', '/factures/FA-2026-000001.pdf');

        self::assertResponseRedirects('/connexion');
    }

    public function testLAdministrateurOuvreLaFactureEtLaVoitDansLeBackOffice(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));

        $this->client->request('GET', '/factures/FA-2026-000001.pdf');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/admin/invoice');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'FA-2026-000001');
    }

    public function testUnNumeroInconnuDonne404(): void
    {
        $this->client->loginUser($this->passenger);

        $this->client->request('GET', '/factures/FA-2026-999999.pdf');

        self::assertResponseStatusCodeSame(404);
    }
}
