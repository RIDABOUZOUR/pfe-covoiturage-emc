<?php

namespace App\Tests\Integration\Domain\Booking;

use App\Domain\Booking\BookingReference;
use App\Domain\Booking\BookingRequest;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\BookTrip;
use App\Domain\Booking\CannotBookOwnTrip;
use App\Domain\Booking\Event\BookingConfirmed;
use App\Domain\Booking\InvalidBookingRequest;
use App\Domain\Booking\NotEnoughSeats;
use App\Domain\Booking\TripNotBookable;
use App\Domain\Payment\CardDetails;
use App\Domain\Payment\PaymentDeclined;
use App\Domain\Payment\PaymentType;
use App\Domain\Trip\PortionQuoter;
use App\Domain\Trip\TripStatus;
use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\User;
use App\Repository\BookingRepository;
use App\Repository\PaymentRepository;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use App\Tests\Support\SpyPaymentGateway;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-15 : réserver une portion ; US-16 : 1 à 4 places, toutes ou aucune ; US-17 : paiement simulé ;
 * US-19 : pas de doublon ; US-20 : une place n'est occupée que sur les tronçons réservés.
 */
final class BookTripTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+00:00';

    private User $driver;
    private User $passenger;
    /** Agadir 08:00 → Essaouira 10:00 → Safi 12:00 → Casablanca 14:00, 125 + 95 + 170 DH, 3 places. */
    private Trip $trip;
    private int $confirmedEvents = 0;

    protected function setUp(): void
    {
        self::bootKernel();
        static::mockTime(self::NOW);

        $this->driver = UserFactory::createOne();
        $this->passenger = UserFactory::createOne();
        $day = new \DateTimeImmutable('2026-12-02 08:00:00+00:00');
        $this->trip = TripFactory::createOne([
            'vehicle' => VehicleFactory::createOne(['owner' => $this->driver, 'seats' => 4]),
            'totalSeats' => 3,
            'stops' => [
                [CityFactory::createOne(['name' => 'Agadir']), $day, null],
                [CityFactory::createOne(['name' => 'Essaouira']), $day->modify('+2 hours'), 12_500],
                [CityFactory::createOne(['name' => 'Safi']), $day->modify('+4 hours'), 9_500],
                [CityFactory::createOne(['name' => 'Casablanca']), $day->modify('+6 hours'), 17_000],
            ],
        ]);

        self::getContainer()->get(EventDispatcherInterface::class)
            ->addListener(BookingConfirmed::class, function (): void {
                ++$this->confirmedEvents;
            });
    }

    public function testLePrixEstCeluiDeLaPortionMultiplieParLeNombreDePlaces(): void
    {
        $booking = $this->book(from: 1, to: 3, seats: 2);

        self::assertSame(53_000, $booking->getTotalPriceCents(), '(95 + 170 DH) × 2 places.');
        self::assertSame('Essaouira → Casablanca', $booking->getPortion());
        self::assertSame(BookingStatus::Confirmed, $booking->getStatus());
    }

    public function testLePrixEstFigeALaReservation(): void
    {
        $booking = $this->book(from: 0, to: 1);
        $this->entityManager()->getConnection()->executeStatement('UPDATE trip_segment SET price_cents = 99900 WHERE trip_id = ?', [$this->trip->getId()]);
        $this->entityManager()->clear();

        self::assertSame(12_500, $this->bookings()->find($booking->getId())?->getTotalPriceCents());
    }

    public function testLesPlacesNeSontOccupeesQueSurLesTronconsTraverses(): void
    {
        $this->book(from: 1, to: 2, seats: 2);

        self::assertSame([0, 2, 0], $this->seatsBookedInDatabase());
    }

    public function testLesPlacesDisponiblesSontCellesDuTronconLePlusCharge(): void
    {
        $this->book(from: 1, to: 2, seats: 3, passenger: UserFactory::createOne()); // Essaouira → Safi complet

        try {
            $this->book(from: 0, to: 3);
            self::fail('Un tronçon complet sur la portion aurait dû suffire à refuser.');
        } catch (NotEnoughSeats $e) {
            self::assertSame(0, $e->freeSeats);
            self::assertSame('Il n\'y a plus de place sur cette portion.', $e->getMessage());
        }
    }

    public function testLaMonteeDoitEtreAvantLaDescente(): void
    {
        $this->expectExceptionObject(InvalidBookingRequest::portion());
        $this->book(from: 2, to: 1);
    }

    public function testOnNeReservePasSonPropreTrajet(): void
    {
        $this->expectException(CannotBookOwnTrip::class);
        $this->book(from: 0, to: 3, passenger: $this->driver);
    }

    public function testOnNeReservePasUnTrajetAnnule(): void
    {
        $this->trip->setStatus(TripStatus::Cancelled);
        $this->entityManager()->flush();

        $this->expectExceptionObject(TripNotBookable::cancelled());
        $this->book(from: 0, to: 3);
    }

    public function testOnNeMontePasAUneEtapeDejaPassee(): void
    {
        static::mockTime('2026-12-02 09:00:00+00:00'); // Agadir est parti, Essaouira pas encore

        try {
            $this->book(from: 0, to: 3);
            self::fail('La montée à Agadir est passée.');
        } catch (TripNotBookable $e) {
            self::assertSame(TripNotBookable::boardingPassed()->getMessage(), $e->getMessage());
        }

        self::assertSame(17_000 * 2, $this->book(from: 2, to: 3, seats: 2)->getTotalPriceCents(), 'Safi → Casablanca reste réservable.');
    }

    public function testChaqueReservationRecoitUneReferenceUnique(): void
    {
        $first = $this->book(from: 0, to: 1);
        $second = $this->book(from: 0, to: 1);

        self::assertMatchesRegularExpression(BookingReference::PATTERN, $first->getReference());
        self::assertNotSame($first->getReference(), $second->getReference());
    }

    /** US-16 */
    public function testOnReserveDeUnAQuatrePlaces(): void
    {
        foreach ([0, 5] as $seats) {
            try {
                $this->book(from: 0, to: 1, seats: $seats);
                self::fail(\sprintf('%d place(s) aurait dû être refusé.', $seats));
            } catch (InvalidBookingRequest $e) {
                self::assertSame('Vous pouvez réserver de 1 à 4 places.', $e->getMessage());
            }
        }
        self::assertSame([0, 0, 0], $this->seatsBookedInDatabase());
    }

    /** US-16 : toutes les places ensemble, ou aucune. */
    public function testSansAssezDePlacesRienNEstReserve(): void
    {
        $this->book(from: 0, to: 1, passenger: UserFactory::createOne());

        try {
            $this->book(from: 0, to: 3, seats: 3);
            self::fail('Il ne reste que 2 places sur Agadir → Essaouira.');
        } catch (NotEnoughSeats $e) {
            self::assertSame('Il ne reste que 2 places sur cette portion.', $e->getMessage());
        }

        self::assertSame([1, 0, 0], $this->seatsBookedInDatabase());
        self::assertSame(1, $this->bookings()->count([]));
    }

    /** US-19 : un formulaire envoyé deux fois donne une seule réservation. */
    public function testLaMemeCleDonneUneSeuleReservation(): void
    {
        $key = Uuid::v4()->toRfc4122();

        $first = $this->book(from: 0, to: 3, seats: 2, key: $key);
        $second = $this->book(from: 0, to: 3, seats: 2, key: $key);

        self::assertSame($first->getId(), $second->getId());
        self::assertSame(1, $this->bookings()->count([]));
        self::assertSame([2, 2, 2], $this->seatsBookedInDatabase(), 'Les places ne sont comptées qu\'une fois.');
        self::assertSame(1, $this->confirmedEvents, 'La confirmation n\'est annoncée qu\'une fois.');
    }

    /** US-19 */
    public function testUneCleDejaUtiliseeParUnAutrePassagerEstRefusee(): void
    {
        $key = Uuid::v4()->toRfc4122();
        $this->book(from: 0, to: 1, key: $key, passenger: UserFactory::createOne());

        $this->expectExceptionObject(InvalidBookingRequest::keyAlreadyUsed());
        $this->book(from: 0, to: 1, key: $key);
    }

    /** US-20 : trajet à 1 place, un passager descend à Essaouira, un autre y monte. */
    public function testUnePlaceLibereeAUneEtapePeutEtreRevendue(): void
    {
        $trip = TripFactory::new()
            ->through([CityFactory::createOne(), CityFactory::createOne(), CityFactory::createOne()], new \DateTimeImmutable('2026-12-03 08:00:00+00:00'))
            ->create(['totalSeats' => 1]);

        $first = $this->book(from: 0, to: 1, trip: $trip);
        $second = $this->book(from: 1, to: 2, trip: $trip, passenger: UserFactory::createOne());

        self::assertSame(BookingStatus::Confirmed, $first->getStatus());
        self::assertSame(BookingStatus::Confirmed, $second->getStatus());
    }

    /** US-18 : la base refuse elle-même de vendre plus de places qu'un tronçon n'en a. */
    public function testLaBaseRefuseDeDepasserLaCapacite(): void
    {
        $this->expectException(DriverException::class);
        $this->entityManager()->getConnection()->executeStatement('UPDATE trip_segment SET seats_booked = capacity + 1 WHERE trip_id = ?', [$this->trip->getId()]);
    }

    /** US-17 */
    public function testLaReservationEstPayeeDuMontantTotal(): void
    {
        $booking = $this->book(from: 1, to: 3, seats: 2);

        $this->entityManager()->clear();
        $payments = self::getContainer()->get(PaymentRepository::class)->findBy(['booking' => $booking->getId()]);
        self::assertCount(1, $payments);
        self::assertSame(PaymentType::Charge, $payments[0]->getType());
        self::assertSame(53_000, $payments[0]->getAmountCents());
        self::assertSame('4242', $payments[0]->getCardLast4());
        self::assertMatchesRegularExpression('/^SIM-[0-9A-F]{12}$/', $payments[0]->getProviderRef());
    }

    /** US-17 : paiement refusé, aucune réservation et aucune place consommée. */
    public function testUnPaiementRefuseNeReserveRien(): void
    {
        try {
            $this->book(from: 0, to: 3, seats: 2, card: '4000 0000 0000 0002');
            self::fail('La carte se terminant par 0002 aurait dû être refusée.');
        } catch (PaymentDeclined $e) {
            self::assertStringContainsString('aucune place n\'est réservée', $e->getMessage());
        }

        self::assertSame(0, $this->bookings()->count([]));
        self::assertSame(0, self::getContainer()->get(PaymentRepository::class)->count([]));
        self::assertSame([0, 0, 0], $this->seatsBookedInDatabase());
        self::assertSame(0, $this->confirmedEvents);
    }

    /** US-17 / US-19 : la même demande envoyée deux fois ne débite qu'une fois. */
    public function testLaMemeCleNeDebiteQuUneFois(): void
    {
        $gateway = new SpyPaymentGateway();
        $key = Uuid::v4()->toRfc4122();

        $this->book(from: 0, to: 1, key: $key, service: $this->bookTripWith($gateway));
        $this->book(from: 0, to: 1, key: $key, service: $this->bookTripWith($gateway));

        self::assertSame([12_500], $gateway->charges);
    }

    /** US-17 : débit accepté puis échec d'écriture, la banque rembourse et rien n'est enregistré. */
    public function testUnDebitSuiviDUnEchecDEcritureEstRembourse(): void
    {
        $connection = $this->entityManager()->getConnection();
        $tripId = $this->trip->getId();
        // Juste après le débit, la capacité tombe à 1 en base : écrire 2 places réservées viole le CHECK.
        $gateway = new SpyPaymentGateway(static function () use ($connection, $tripId): void {
            $connection->executeStatement('UPDATE trip_segment SET capacity = 1 WHERE trip_id = ?', [$tripId]);
        });

        try {
            $this->book(from: 0, to: 1, seats: 2, service: $this->bookTripWith($gateway));
            self::fail('L\'écriture aurait dû échouer.');
        } catch (DriverException) {
        }

        self::assertSame([25_000], $gateway->charges);
        self::assertSame([25_000], $gateway->refunds, 'Le débit est remboursé.');
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM booking'));
        self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM payment'));
    }

    private function bookTripWith(SpyPaymentGateway $gateway): BookTrip
    {
        $container = self::getContainer();

        return new BookTrip(
            $this->entityManager(),
            $this->bookings(),
            $container->get(PortionQuoter::class),
            $container->get(ClockInterface::class),
            $container->get(EventDispatcherInterface::class),
            $gateway,
            new NullLogger(),
        );
    }

    private function book(int $from, int $to, int $seats = 1, ?string $key = null, ?User $passenger = null, ?Trip $trip = null, string $card = '4242 4242 4242 4242', ?BookTrip $service = null): Booking
    {
        return ($service ?? self::getContainer()->get(BookTrip::class))(
            $passenger ?? $this->passenger,
            new BookingRequest($trip ?? $this->trip, $from, $to, $seats, $key ?? Uuid::v4()->toRfc4122(), CardDetails::fromInput($card, '12/28', '123', new \DateTimeImmutable(self::NOW))),
        );
    }

    /** @return list<int> */
    private function seatsBookedInDatabase(): array
    {
        return array_map(intval(...), $this->entityManager()->getConnection()->fetchFirstColumn(
            'SELECT seats_booked FROM trip_segment WHERE trip_id = ? ORDER BY position',
            [$this->trip->getId()],
        ));
    }

    private function bookings(): BookingRepository
    {
        return self::getContainer()->get(BookingRepository::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
