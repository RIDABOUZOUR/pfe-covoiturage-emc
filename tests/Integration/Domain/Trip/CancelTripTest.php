<?php

namespace App\Tests\Integration\Domain\Trip;

use App\Domain\Booking\BookingStatus;
use App\Domain\Payment\PaymentType;
use App\Domain\Trip\CancelTrip;
use App\Domain\Trip\CancelTripData;
use App\Domain\Trip\Event\TripCancelled;
use App\Domain\Trip\TripNotCancellable;
use App\Domain\Trip\TripStatus;
use App\Entity\Trip;
use App\Entity\User;
use App\Repository\BookingRepository;
use App\Repository\TripRepository;
use App\Tests\Factory\BookingFactory;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-12 : annuler un trajet, seulement avant le départ.
 */
final class CancelTripTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+00:00';

    private User $driver;
    private Trip $trip;

    /** @var list<array{TripCancelled, TripStatus}> événement et statut en base au moment où il est reçu */
    private array $events = [];

    protected function setUp(): void
    {
        self::bootKernel();
        static::mockTime(self::NOW);

        $this->driver = UserFactory::createOne();
        $this->trip = $this->tripOf($this->driver, '2026-12-02 08:00:00+00:00');

        self::getContainer()->get(EventDispatcherInterface::class)
            ->addListener(TripCancelled::class, function (TripCancelled $event): void {
                $status = self::getContainer()->get(EntityManagerInterface::class)->getConnection()
                    ->fetchOne('SELECT status FROM trip WHERE id = ?', [$event->trip->getId()]);
                $this->events[] = [$event, TripStatus::from((string) $status)];
            });
    }

    public function testUnTrajetAVenirEstAnnuleAvecSaDateEtSonMotif(): void
    {
        $this->cancel('Voiture en panne.');

        $trip = $this->reload();
        self::assertSame(TripStatus::Cancelled, $trip->getStatus());
        self::assertSame('2026-12-01 10:00', $trip->getCancelledAt()?->format('Y-m-d H:i'));
        self::assertSame('Voiture en panne.', $trip->getCancellationReason());
    }

    public function testUnMotifVideEstEnregistreCommeAbsent(): void
    {
        $this->cancel('   ');

        self::assertNull($this->reload()->getCancellationReason());
    }

    public function testUnMotifTropLongEstRefuse(): void
    {
        try {
            $this->cancel(str_repeat('a', 301));
            self::fail('Le motif trop long aurait dû être refusé.');
        } catch (\InvalidArgumentException) {
        }

        self::assertSame(TripStatus::Published, $this->reload()->getStatus());
    }

    public function testOnNAnnulePlusUnTrajetParti(): void
    {
        static::mockTime('2026-12-02 08:00:00+00:00');

        $this->expectException(TripNotCancellable::class);
        $this->cancel();
    }

    public function testOnNAnnulePasDeuxFoisLeMemeTrajet(): void
    {
        $this->cancel();

        $this->expectException(TripNotCancellable::class);
        $this->cancel();
    }

    public function testSeulLeConducteurAnnuleSonTrajet(): void
    {
        try {
            self::getContainer()->get(CancelTrip::class)(UserFactory::createOne(), $this->trip, new CancelTripData());
            self::fail('Un autre utilisateur n\'aurait pas dû pouvoir annuler.');
        } catch (TripNotCancellable) {
        }

        self::assertSame(TripStatus::Published, $this->reload()->getStatus());
    }

    public function testTripCancelledEstDeclencheUneFoisApresLEnregistrement(): void
    {
        $this->cancel('Imprévu');

        self::assertCount(1, $this->events);
        [$event, $statusInDatabase] = $this->events[0];
        self::assertSame($this->trip->getId(), $event->trip->getId());
        self::assertSame(TripStatus::Cancelled, $statusInDatabase, 'L\'événement part une fois l\'annulation enregistrée.');
    }

    public function testLeTrajetAnnuleDisparaitDesRecherches(): void
    {
        $repository = self::getContainer()->get(TripRepository::class);
        self::assertCount(1, $repository->findUpcomingPublished(new \DateTimeImmutable(self::NOW)));

        $this->cancel();

        self::assertSame([], $repository->findUpcomingPublished(new \DateTimeImmutable(self::NOW)));
    }

    public function testLeNombreDAnnulationsDuConducteurAugmenteDeUn(): void
    {
        $repository = self::getContainer()->get(TripRepository::class);
        $other = UserFactory::createOne();
        $this->tripOf($other, '2026-12-03 08:00:00+00:00', TripStatus::Cancelled);
        self::assertSame(0, $repository->countCancelledByDriver($this->driver));

        $this->cancel();

        self::assertSame(1, $repository->countCancelledByDriver($this->driver));
        self::assertSame(1, $repository->countCancelledByDriver($other), 'Les annulations des autres ne comptent pas.');
    }

    /** US-15 : un trajet ne peut pas être annulé sans ses réservations, remboursées à 100 %. */
    public function testLesReservationsSontAnnuleesParLeConducteurEtRembourseesEnTotalite(): void
    {
        $booking = BookingFactory::createOne(['trip' => $this->trip, 'seats' => 2]);
        $alreadyCancelled = BookingFactory::createOne(['trip' => $this->trip, 'status' => BookingStatus::CancelledByPassenger]);

        $this->cancel();

        $this->reload();
        $bookings = self::getContainer()->get(BookingRepository::class);
        $booking = $bookings->find($booking->getId());
        self::assertSame(BookingStatus::CancelledByDriver, $booking?->getStatus());
        self::assertSame(20_000, $booking->getRefundCents(), '2 places × 100 DH, remboursées à 100 %.');
        self::assertSame('2026-12-01 10:00', $booking->getCancelledAt()?->format('Y-m-d H:i'));
        self::assertSame(BookingStatus::CancelledByPassenger, $bookings->find($alreadyCancelled->getId())?->getStatus(), 'Une réservation déjà annulée ne change pas.');
    }

    /** US-17 : le remboursement passe par la banque simulée et laisse une trace. */
    public function testLeRemboursementEstUnPaiementDeLaBanque(): void
    {
        $booking = BookingFactory::createOne(['trip' => $this->trip, 'seats' => 2]);

        $this->cancel();

        $this->reload();
        $booking = self::getContainer()->get(BookingRepository::class)->find($booking->getId());
        $refund = $booking?->getRefund();
        self::assertNotNull($refund);
        self::assertSame(PaymentType::Refund, $refund->getType());
        self::assertSame(20_000, $refund->getAmountCents());
        self::assertSame('4242', $refund->getCardLast4(), 'Le remboursement revient sur la carte du débit.');
        self::assertStringStartsWith('SIM-', $refund->getProviderRef());
        self::assertNotSame($booking->getCharge()?->getProviderRef(), $refund->getProviderRef());
    }

    private function cancel(?string $reason = null): void
    {
        $data = new CancelTripData();
        $data->reason = $reason;
        self::getContainer()->get(CancelTrip::class)($this->driver, $this->trip, $data);
    }

    private function tripOf(User $driver, string $departure, TripStatus $status = TripStatus::Published): Trip
    {
        return TripFactory::new()
            ->through([CityFactory::createOne(), CityFactory::createOne()], new \DateTimeImmutable($departure))
            ->create(['vehicle' => VehicleFactory::createOne(['owner' => $driver]), 'status' => $status]);
    }

    private function reload(): Trip
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $trip = self::getContainer()->get(TripRepository::class)->find($this->trip->getId());
        self::assertNotNull($trip);

        return $trip;
    }
}
