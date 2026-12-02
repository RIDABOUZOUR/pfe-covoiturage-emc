<?php

namespace App\Tests\Integration\Domain\Notification;

use App\Domain\Booking\BookingRequest;
use App\Domain\Booking\BookTrip;
use App\Domain\Booking\CancelBooking;
use App\Domain\Payment\CardDetails;
use App\Domain\Trip\CancelTrip;
use App\Domain\Trip\CancelTripData;
use App\Domain\Trip\EditTrip;
use App\Domain\Trip\TripData;
use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\User;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-31 : le passager est prévenu par email à chaque événement qui touche sa réservation. Les emails restent
 * dans la file en mémoire (when@test) : rien n'est envoyé.
 */
final class PassengerEmailsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+00:00';

    private User $driver;
    private User $amina;
    private User $omar;
    private Trip $trip;

    protected function setUp(): void
    {
        self::bootKernel();
        static::mockTime(self::NOW);
        $this->driver = UserFactory::createOne(['firstName' => 'Youssef', 'phone' => '+212612345678']);
        $this->amina = UserFactory::createOne(['firstName' => 'Amina', 'email' => 'amina@example.test']);
        $this->omar = UserFactory::createOne(['firstName' => 'Omar', 'email' => 'omar@example.test']);
        // Jeudi 3 décembre : 08:00 Agadir, 10:00 Essaouira, 12:00 Safi (heure du Maroc, UTC+0 en décembre), à plus de 24 h.
        $this->trip = TripFactory::new()->through([
            CityFactory::createOne(['name' => 'Agadir']),
            CityFactory::createOne(['name' => 'Essaouira']),
            CityFactory::createOne(['name' => 'Safi']),
        ], new \DateTimeImmutable('2026-12-03 08:00:00+00:00'))->create([
            'vehicle' => VehicleFactory::createOne(['owner' => $this->driver, 'brand' => 'Dacia', 'model' => 'Logan', 'color' => 'Gris', 'plate' => '12345-A-6', 'seats' => 4]),
        ]);
    }

    public function testLaReservationConfirmeeEstEnvoyeeAuPassagerAvecLeConducteurEtLaPlaque(): void
    {
        $booking = $this->book($this->amina, 0, 1, 2);

        $email = $this->onlyEmail();
        self::assertSame('amina@example.test', $email->getTo()[0]->getAddress());
        self::assertSame('no-reply@covoiturage.test', $email->getFrom()[0]->getAddress());
        self::assertSame('Réservation confirmée : Agadir → Essaouira, jeudi 3 décembre', $email->getSubject());
        $text = (string) $email->getTextBody();
        self::assertStringContainsString('Bonjour Amina,', $text);
        self::assertStringContainsString('Réservation : '.$booking->getReference(), $text);
        self::assertStringContainsString('Portion : Agadir 08:00 → Essaouira 10:00', $text);
        self::assertStringContainsString('Places : 2', $text);
        self::assertStringContainsString("Montant : 200,00\u{00A0}DH", $text);
        self::assertStringContainsString('Conducteur : Youssef, +212612345678', $text);
        self::assertStringContainsString('Véhicule : Dacia Logan, gris, 12345-A-6', $text);
        // Pas de requête web ici, comme pour app:demo:load : le lien suit DEFAULT_URI, port compris (.env.test).
        self::assertStringContainsString('http://covoiturage.test:8080/reservations/'.$booking->getReference(), $text);
        $html = (string) $email->getHtmlBody();
        self::assertStringContainsString('href="http://covoiturage.test:8080/reservations/'.$booking->getReference().'"', $html);
        self::assertStringContainsString('12345-A-6', $html);
    }

    public function testUnDecalageNePrevientQueLesPassagersDontLaPortionBouge(): void
    {
        $this->book($this->amina, 0, 1); // Agadir → Essaouira : ne bouge pas
        $this->book($this->omar, 1, 2);  // Essaouira → Safi : l'arrivée à Safi bouge
        $this->clearEmails();

        $data = TripData::fromTrip($this->trip);
        $data->stops[2]->at = $data->stops[2]->at?->modify('+15 minutes');
        self::getContainer()->get(EditTrip::class)($this->driver, $this->trip, $data);

        $email = $this->onlyEmail();
        self::assertSame('omar@example.test', $email->getTo()[0]->getAddress());
        self::assertSame('Horaires modifiés : Essaouira → Safi, jeudi 3 décembre', $email->getSubject());
        self::assertStringContainsString("- montée à Essaouira : 10:00 (inchangé)\n- descente à Safi : 12:00 devient 12:15\n\nSi ces horaires", (string) $email->getTextBody());
        self::assertStringContainsString('<s>12:00</s> <strong>12:15</strong>', (string) $email->getHtmlBody());
    }

    public function testLAnnulationDuTrajetPrevientChaqueReservationConfirmeeAvecLeMotif(): void
    {
        $this->book($this->amina, 0, 2);
        $omar = $this->book($this->omar, 1, 2);
        self::getContainer()->get(CancelBooking::class)($this->omar, $omar, 10_000);
        $this->clearEmails();

        $data = new CancelTripData();
        $data->reason = 'Voiture en panne';
        self::getContainer()->get(CancelTrip::class)($this->driver, $this->trip, $data);

        $email = $this->onlyEmail(); // Omar avait déjà annulé : il n'est pas prévenu une seconde fois
        self::assertSame('amina@example.test', $email->getTo()[0]->getAddress());
        self::assertSame('Trajet annulé : Agadir → Safi, jeudi 3 décembre', $email->getSubject());
        $text = (string) $email->getTextBody();
        self::assertStringContainsString("nous vous remboursons 200,00\u{00A0}DH, soit 100 %", $text);
        self::assertStringContainsString('Motif du conducteur : Voiture en panne', $text);
    }

    public function testLePassagerQuiAnnuleRecoitLaConfirmationAvecLeMontantRembourse(): void
    {
        $booking = $this->book($this->amina, 0, 1);
        $this->clearEmails();

        self::getContainer()->get(CancelBooking::class)($this->amina, $booking, 10_000);

        $email = $this->onlyEmail();
        self::assertSame('Annulation confirmée : Agadir → Essaouira, jeudi 3 décembre', $email->getSubject());
        self::assertStringContainsString("Nous vous remboursons 100,00\u{00A0}DH.", (string) $email->getTextBody());
    }

    public function testLesEmailsSontMisEnFileEtNonEnvoyesPendantLaRequete(): void
    {
        $this->book($this->amina, 0, 1);

        $transport = self::getContainer()->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);
        $sent = $transport->getSent();
        self::assertCount(1, $sent);
        self::assertInstanceOf(SendEmailMessage::class, $sent[0]->getMessage());
    }

    public function testUnMailerEnPanneNEmpechePasLaReservation(): void
    {
        self::getContainer()->set(MailerInterface::class, new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                throw new \RuntimeException('file indisponible');
            }
        });

        $booking = $this->book($this->amina, 0, 1);

        self::assertNotNull($booking->getId());
    }

    private function book(User $passenger, int $from, int $to, int $seats = 1): Booking
    {
        return self::getContainer()->get(BookTrip::class)(
            $passenger,
            new BookingRequest($this->trip, $from, $to, $seats, Uuid::v4()->toRfc4122(), CardDetails::fromInput('4242 4242 4242 4242', '12/28', '123', new \DateTimeImmutable(self::NOW))),
        );
    }

    private function onlyEmail(): Email
    {
        $emails = self::getMailerMessages();
        self::assertCount(1, $emails);
        self::assertInstanceOf(Email::class, $emails[0]);

        return $emails[0];
    }

    private function clearEmails(): void
    {
        self::getContainer()->get('mailer.message_logger_listener')->reset();
    }
}
