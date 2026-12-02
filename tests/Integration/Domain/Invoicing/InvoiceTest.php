<?php

namespace App\Tests\Integration\Domain\Invoicing;

use App\Domain\Booking\BookingRequest;
use App\Domain\Booking\BookTrip;
use App\Domain\Booking\CancelBooking;
use App\Domain\Invoicing\InvoicePdf;
use App\Domain\Invoicing\InvoiceType;
use App\Domain\Invoicing\IssueInvoice;
use App\Domain\Payment\CardDetails;
use App\Domain\Trip\CancelTrip;
use App\Domain\Trip\CancelTripData;
use App\Entity\Booking;
use App\Entity\City;
use App\Entity\Invoice;
use App\Entity\Trip;
use App\Entity\User;
use App\Repository\InvoiceRepository;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-32 : le passager reçoit une facture après son paiement et un avoir après un remboursement.
 */
final class InvoiceTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+00:00';

    private User $driver;
    private User $amina;
    private City $agadir;
    private City $essaouira;
    private Trip $trip;

    protected function setUp(): void
    {
        self::bootKernel();
        static::mockTime(self::NOW);
        $this->driver = UserFactory::createOne();
        $this->amina = UserFactory::createOne(['firstName' => 'Amina', 'lastName' => 'Tazi', 'email' => 'amina@example.test']);
        $this->agadir = CityFactory::createOne(['name' => 'Agadir']);
        $this->essaouira = CityFactory::createOne(['name' => 'Essaouira']);
        $this->trip = $this->tripOn('2026-12-03 08:00:00+00:00'); // à plus de 24 h : remboursement de 100 %
    }

    public function testChaquePaiementRecoitUneFactureNumeroteeSansTrou(): void
    {
        $first = $this->book($this->amina);
        $second = $this->book(UserFactory::createOne());

        self::assertSame(['FA-2026-000001'], $this->numbers($first));
        self::assertSame(['FA-2026-000002'], $this->numbers($second));
        $invoice = $this->invoices()->findForBooking($first)[0];
        self::assertSame(InvoiceType::Invoice, $invoice->getType());
        self::assertSame(20_000, $invoice->getAmountCents(), 'Le montant débité : 2 places à 100,00 DH.');
        self::assertSame($this->amina->getId(), $invoice->getRecipient()->getId());
    }

    public function testLaFactureNEstEmiseQuUneFoisMemeSiLeFormulaireEstRenvoye(): void
    {
        $key = Uuid::v4()->toRfc4122();
        $booking = $this->book($this->amina, key: $key);
        $this->book($this->amina, key: $key);

        self::assertSame(['FA-2026-000001'], $this->numbers($booking));
        $charge = $booking->getCharge();
        self::assertNotNull($charge);
        self::assertSame('FA-2026-000001', self::getContainer()->get(IssueInvoice::class)($charge)->getNumber(), 'Idempotent : la même pièce est renvoyée.');
    }

    public function testUnRemboursementTotalDonneUnAvoirDuMontantRembourseDansSaPropreSerie(): void
    {
        $booking = $this->book($this->amina);

        self::getContainer()->get(CancelBooking::class)($this->amina, $booking, 20_000);

        self::assertSame(['FA-2026-000001', 'AV-2026-000001'], $this->numbers($booking));
        $credit = $this->invoices()->findForBooking($booking)[1];
        self::assertSame(InvoiceType::CreditNote, $credit->getType());
        self::assertSame(20_000, $credit->getAmountCents());
        self::assertSame('FA-2026-000001', $credit->getSnapshot()['creditedNumber']);
    }

    public function testUnRemboursementPartielDonneUnAvoirDeLaMoitie(): void
    {
        $booking = $this->book($this->amina, $this->tripOn('2026-12-02 08:00:00+00:00')); // dans 22 h : 50 %

        self::getContainer()->get(CancelBooking::class)($this->amina, $booking, 10_000);

        self::assertSame(10_000, $this->invoices()->findForBooking($booking)[1]->getAmountCents());
    }

    public function testAucunAvoirQuandRienNEstRembourse(): void
    {
        $booking = $this->book($this->amina, $this->tripOn('2026-12-01 11:00:00+00:00')); // dans 1 h : rien

        self::getContainer()->get(CancelBooking::class)($this->amina, $booking, 0);

        self::assertSame(['FA-2026-000001'], $this->numbers($booking));
    }

    public function testLAnnulationDuTrajetDonneUnAvoirAChaqueReservation(): void
    {
        $amina = $this->book($this->amina);
        $omar = $this->book(UserFactory::createOne());

        self::getContainer()->get(CancelTrip::class)($this->driver, $this->trip, new CancelTripData());

        self::assertSame(['FA-2026-000001', 'AV-2026-000001'], $this->numbers($amina));
        self::assertSame(['FA-2026-000002', 'AV-2026-000002'], $this->numbers($omar));
        self::assertStringContainsString('annulé par le conducteur', (string) $this->invoices()->findForBooking($amina)[1]->getSnapshot()['reason']);
    }

    public function testLaNumerotationRepartAUnAuChangementDAnnee(): void
    {
        $this->book($this->amina);
        static::mockTime('2027-01-02 10:00:00+00:00');

        $next = $this->book(UserFactory::createOne(), $this->tripOn('2027-01-05 08:00:00+00:00'));

        self::assertSame(['FA-2027-000001'], $this->numbers($next));
    }

    public function testUneErreurDEmissionNEmpechePasLaReservationEtLaCommandeLaRattrape(): void
    {
        $broken = $this->createStub(EntityManagerInterface::class);
        $broken->method('wrapInTransaction')->willThrowException(new \RuntimeException('base indisponible'));
        $container = self::getContainer();
        $container->set(IssueInvoice::class, new IssueInvoice($broken, $this->invoices(), $container->get(ClockInterface::class), ['name' => 'X', 'address' => 'Y', 'ice' => 'Z']));

        $booking = $this->book($this->amina);

        self::assertNotNull($booking->getId(), 'La réservation est enregistrée malgré la panne.');
        self::assertSame([], $this->numbers($booking));

        self::ensureKernelShutdown();
        self::bootKernel();
        $tester = new CommandTester(new Application(self::$kernel)->find('app:invoices:issue'));
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('FA-2026-000001', $tester->getDisplay());
        self::assertSame(['FA-2026-000001'], $this->numbers($booking));
    }

    public function testLaFactureGardeLeNomDuMomentDeLEmission(): void
    {
        $booking = $this->book($this->amina);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $user = $em->find(User::class, $this->amina->getId());
        \assert($user instanceof User);
        $user->setLastName('Bennani');
        $em->flush();

        $html = self::getContainer()->get(InvoicePdf::class)->html($this->invoices()->findForBooking($booking)[0]);

        self::assertStringContainsString('Amina Tazi', $html);
        self::assertStringNotContainsString('Bennani', $html);
    }

    public function testLePdfContientLeNumeroLaLigneEtLeTotal(): void
    {
        $invoice = $this->invoices()->findForBooking($this->book($this->amina))[0];
        $pdf = self::getContainer()->get(InvoicePdf::class);

        self::assertStringStartsWith('%PDF', $pdf->render($invoice));
        $html = $pdf->html($invoice);
        self::assertStringContainsString('FA-2026-000001', $html);
        self::assertStringContainsString('Covoiturage Agadir → Essaouira', $html);
        self::assertStringContainsString("200,00\u{00A0}DH", $html);
        self::assertStringContainsString('Pas de TVA', $html);
    }

    public function testLaFactureEstJointeALaConfirmationEtLAvoirALAnnulation(): void
    {
        $booking = $this->book($this->amina);
        self::getContainer()->get(CancelBooking::class)($this->amina, $booking, 20_000);

        $emails = self::getMailerMessages();
        self::assertCount(2, $emails);
        self::assertSame(['FA-2026-000001.pdf'], $this->attachments($emails[0]));
        self::assertSame(['AV-2026-000001.pdf'], $this->attachments($emails[1]));
    }

    private function tripOn(string $departure): Trip
    {
        return TripFactory::new()->through([$this->agadir, $this->essaouira], new \DateTimeImmutable($departure))->create(['vehicle' => VehicleFactory::createOne(['owner' => $this->driver, 'seats' => 4]), 'totalSeats' => 4]);
    }

    private function book(User $passenger, ?Trip $trip = null, ?string $key = null): Booking
    {
        return self::getContainer()->get(BookTrip::class)(
            $passenger,
            new BookingRequest($trip ?? $this->trip, 0, 1, 2, $key ?? Uuid::v4()->toRfc4122(), CardDetails::fromInput('4242 4242 4242 4242', '12/28', '123', new \DateTimeImmutable(self::NOW))),
        );
    }

    private function invoices(): InvoiceRepository
    {
        return self::getContainer()->get(InvoiceRepository::class);
    }

    /** @return list<string> */
    private function numbers(Booking $booking): array
    {
        return array_map(static fn (Invoice $i): string => $i->getNumber(), $this->invoices()->findForBooking($booking));
    }

    /** @return list<string> */
    private function attachments(object $email): array
    {
        self::assertInstanceOf(Email::class, $email);

        return array_map(static fn (DataPart $part): string => (string) $part->getFilename(), $email->getAttachments());
    }
}
