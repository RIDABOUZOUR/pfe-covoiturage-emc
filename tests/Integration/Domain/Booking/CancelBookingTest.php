<?php

namespace App\Tests\Integration\Domain\Booking;

use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\CancelBooking;
use App\Domain\Booking\CancellationRefused;
use App\Domain\Booking\Event\BookingCancelledByPassenger;
use App\Domain\Booking\RefundPolicy;
use App\Domain\Booking\RefundQuote;
use App\Domain\Payment\PaymentType;
use App\Domain\Trip\PortionQuoter;
use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\User;
use App\Tests\Factory\BookingFactory;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use App\Tests\Support\SpyPaymentGateway;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-22 : le passager annule sa réservation, remboursée selon le délai avant sa montée ; ses places
 * redeviennent disponibles (US-20).
 */
final class CancelBookingTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private User $passenger;
    /** Agadir 08:00 → Essaouira 10:00 → Safi 12:00 → Casablanca 14:00 le 3 décembre, 125 + 95 + 170 DH, 3 places. */
    private Trip $trip;
    /** Essaouira → Casablanca, 2 places, 530 DH. */
    private Booking $booking;
    private SpyPaymentGateway $gateway;
    private int $events = 0;

    protected function setUp(): void
    {
        self::bootKernel();
        static::mockTime('2026-12-01 10:00:00+00:00');
        $this->passenger = UserFactory::createOne();
        $day = new \DateTimeImmutable('2026-12-03 08:00:00+00:00');
        $this->trip = TripFactory::createOne([
            'vehicle' => VehicleFactory::createOne(['seats' => 4]),
            'totalSeats' => 3,
            'stops' => [
                [CityFactory::createOne(['name' => 'Agadir']), $day, null],
                [CityFactory::createOne(['name' => 'Essaouira']), $day->modify('+2 hours'), 12_500],
                [CityFactory::createOne(['name' => 'Safi']), $day->modify('+4 hours'), 9_500],
                [CityFactory::createOne(['name' => 'Casablanca']), $day->modify('+6 hours'), 17_000],
            ],
        ]);
        $this->booking = BookingFactory::createOne(['trip' => $this->trip, 'passenger' => $this->passenger, 'from' => 1, 'to' => 3, 'seats' => 2]);
        $this->gateway = new SpyPaymentGateway();
        self::getContainer()->get(EventDispatcherInterface::class)
            ->addListener(BookingCancelledByPassenger::class, function (): void {
                ++$this->events;
            });
    }

    public function testAuMoins24HAvantLaMonteeToutEstRembourse(): void
    {
        $quote = $this->cancel(53_000);

        self::assertSame(100, $quote->rate);
        $booking = $this->reloaded();
        self::assertSame(BookingStatus::CancelledByPassenger, $booking->getStatus());
        self::assertSame(53_000, $booking->getRefundCents());
        self::assertEquals(new \DateTimeImmutable('2026-12-01 10:00:00+00:00'), $booking->getCancelledAt());
        self::assertSame([53_000], $this->gateway->refunds);
        self::assertSame(PaymentType::Refund, $booking->getRefund()?->getType());
        self::assertSame(53_000, $booking->getRefund()->getAmountCents());
        self::assertSame(1, $this->events);
    }

    public function testDe2HAMoinsDe24HLaMoitieEstRemboursee(): void
    {
        static::mockTime('2026-12-03 06:00:00+00:00'); // 4 h avant la montée à Essaouira

        $this->cancel(26_500);

        self::assertSame(26_500, $this->reloaded()->getRefundCents());
        self::assertSame([26_500], $this->gateway->refunds);
    }

    public function testMoinsDe2HAvantLaMonteeRienNEstRembourse(): void
    {
        static::mockTime('2026-12-03 08:30:00+00:00'); // le trajet est parti d'Agadir, je monte à 10:00

        $this->cancel(0);

        $booking = $this->reloaded();
        self::assertSame(BookingStatus::CancelledByPassenger, $booking->getStatus());
        self::assertSame(0, $booking->getRefundCents());
        self::assertNull($booking->getRefund());
        self::assertSame([], $this->gateway->refunds);
    }

    public function testMesPlacesRedeviennentDisponiblesSurLesSeulsTronconsDeMaPortion(): void
    {
        BookingFactory::createOne(['trip' => $this->trip, 'from' => 0, 'to' => 2]);
        self::assertSame([1, 3, 2], $this->seatsBooked());

        $this->cancel(53_000);

        self::assertSame([1, 1, 0], $this->seatsBooked());
        $quote = self::getContainer()->get(PortionQuoter::class)->quote($this->trip, 1, 3, 2);
        self::assertTrue($quote->hasEnoughSeats());
    }

    public function testUneReservationDejaAnnuleeNeSAnnulePasDeuxFois(): void
    {
        $this->cancel(53_000);

        $this->expectExceptionObject(CancellationRefused::notCancellable());
        try {
            $this->cancel(53_000);
        } finally {
            self::assertSame([53_000], $this->gateway->refunds);
            self::assertSame([0, 0, 0], $this->seatsBooked());
        }
    }

    public function testUneReservationAnnuleeParLeConducteurNeSAnnulePas(): void
    {
        $this->booking->setStatus(BookingStatus::CancelledByDriver);
        $this->entityManager()->flush();

        $this->expectExceptionObject(CancellationRefused::notCancellable());
        $this->cancel(53_000);
    }

    public function testApresMaMonteeLAnnulationEstRefusee(): void
    {
        static::mockTime('2026-12-03 10:00:00+00:00');

        try {
            $this->cancel(0);
            self::fail('Annulation acceptée après la montée.');
        } catch (CancellationRefused $e) {
            self::assertEquals(CancellationRefused::boardingPassed(), $e);
        }
        self::assertSame(BookingStatus::Confirmed, $this->reloaded()->getStatus());
        self::assertSame(0, $this->events);
    }

    public function testOnNAnnulePasLaReservationDUnAutre(): void
    {
        $this->expectExceptionObject(CancellationRefused::notYours());
        $this->service()(UserFactory::createOne(), $this->booking, 53_000);
    }

    public function testUnMontantAfficheDevenuFauxNAnnuleRien(): void
    {
        // La page affichait 100 % la veille ; entre-temps, le seuil des 24 h est franchi.
        static::mockTime('2026-12-02 10:00:01+00:00');

        try {
            $this->cancel(53_000);
            self::fail('Annulation acceptée avec un montant périmé.');
        } catch (CancellationRefused $e) {
            self::assertEquals(CancellationRefused::refundChanged(), $e);
        }
        self::assertSame(BookingStatus::Confirmed, $this->reloaded()->getStatus());
        self::assertSame([0, 2, 2], $this->seatsBooked());
        self::assertSame([], $this->gateway->refunds);
    }

    private function cancel(int $shownRefundCents): RefundQuote
    {
        return $this->service()($this->passenger, $this->booking, $shownRefundCents);
    }

    private function service(): CancelBooking
    {
        $container = self::getContainer();

        return new CancelBooking(
            $this->entityManager(),
            new RefundPolicy(),
            $container->get(ClockInterface::class),
            $container->get(EventDispatcherInterface::class),
            $container->get('state_machine.booking'),
            $this->gateway,
        );
    }

    private function reloaded(): Booking
    {
        $this->entityManager()->clear();
        $booking = $this->entityManager()->find(Booking::class, $this->booking->getId());
        self::assertNotNull($booking);

        return $booking;
    }

    /** @return list<int> */
    private function seatsBooked(): array
    {
        return array_map(intval(...), $this->entityManager()->getConnection()->fetchFirstColumn(
            'SELECT seats_booked FROM trip_segment WHERE trip_id = ? ORDER BY position',
            [$this->trip->getId()],
        ));
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
