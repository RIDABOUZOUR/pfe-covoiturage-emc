<?php

namespace App\Tests\Integration\Domain\Review;

use App\Domain\Booking\BookingStatus;
use App\Domain\Review\Event\ReviewSubmitted;
use App\Domain\Review\ReviewData;
use App\Domain\Review\ReviewDirection;
use App\Domain\Review\ReviewRefused;
use App\Domain\Review\SubmitReview;
use App\Entity\Booking;
use App\Entity\User;
use App\Repository\ReviewRepository;
use App\Tests\Factory\BookingFactory;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-24 : le passager note le conducteur ; US-25 : le conducteur note son passager. Un avis par réservation et
 * par sens ; la moyenne du conducteur ne compte que les avis de ses passagers.
 */
final class SubmitReviewTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private User $driver;
    private User $passenger;
    private Booking $booking;
    private int $events = 0;

    protected function setUp(): void
    {
        self::bootKernel();
        static::mockTime('2026-12-02 09:00:00+00:00');
        $this->driver = UserFactory::createOne();
        $this->passenger = UserFactory::createOne();
        $this->booking = $this->completedBooking($this->driver, $this->passenger);
        self::getContainer()->get(EventDispatcherInterface::class)
            ->addListener(ReviewSubmitted::class, function (): void {
                ++$this->events;
            });
    }

    public function testLePassagerNoteLeConducteur(): void
    {
        $review = $this->submit($this->passenger, ReviewDirection::PassengerToDriver, 4, '  Ponctuel et prudent.  ');

        self::assertNotNull($review->getId());
        self::assertSame($this->passenger, $review->getAuthor());
        self::assertSame($this->driver, $review->getTarget());
        self::assertSame(4, $review->getRating());
        self::assertSame('Ponctuel et prudent.', $review->getComment());
        self::assertEquals(new \DateTimeImmutable('2026-12-02 09:00:00+00:00'), $review->getCreatedAt());
        self::assertSame(1, $this->events);
    }

    public function testLeConducteurNoteSonPassager(): void
    {
        $review = $this->submit($this->driver, ReviewDirection::DriverToPassenger, 5);

        self::assertSame($this->driver, $review->getAuthor());
        self::assertSame($this->passenger, $review->getTarget());
        self::assertNull($review->getComment());
    }

    public function testUnSeulAvisParSensMaisLesDeuxSensSontPossibles(): void
    {
        $this->submit($this->passenger, ReviewDirection::PassengerToDriver, 4);
        $this->submit($this->driver, ReviewDirection::DriverToPassenger, 5);

        $this->expectExceptionObject(ReviewRefused::alreadyReviewed());
        $this->submit($this->passenger, ReviewDirection::PassengerToDriver, 1);
    }

    public function testLaBaseRefuseUnSecondAvisDansLeMemeSens(): void
    {
        $this->submit($this->passenger, ReviewDirection::PassengerToDriver, 4);
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();

        $this->expectException(DriverException::class);
        $connection->executeStatement(
            "INSERT INTO review (booking_id, author_id, target_id, direction, rating, created_at) VALUES (?, ?, ?, 'passenger_to_driver', 2, NOW())",
            [$this->booking->getId(), $this->passenger->getId(), $this->driver->getId()],
        );
    }

    public function testLaBaseRefuseUneNoteHorsDeUnACinq(): void
    {
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();

        $this->expectException(DriverException::class);
        $connection->executeStatement(
            "INSERT INTO review (booking_id, author_id, target_id, direction, rating, created_at) VALUES (?, ?, ?, 'passenger_to_driver', 6, NOW())",
            [$this->booking->getId(), $this->passenger->getId(), $this->driver->getId()],
        );
    }

    public function testUneNoteHorsDeUnACinqOuUnCommentaireTropLongSontRefuses(): void
    {
        foreach ([[0, null], [6, null], [null, null], [3, str_repeat('a', 1001)]] as [$rating, $comment]) {
            try {
                $this->submit($this->passenger, ReviewDirection::PassengerToDriver, $rating, $comment);
                self::fail('Avis invalide accepté.');
            } catch (ReviewRefused) {
            }
        }
        self::assertNull(self::getContainer()->get(ReviewRepository::class)->findOneFor($this->booking, ReviewDirection::PassengerToDriver));
        self::assertNotNull($this->submit($this->passenger, ReviewDirection::PassengerToDriver, 3, str_repeat('a', 1000))->getId());
    }

    public function testUneReservationNonEffectueeNeSeNotePas(): void
    {
        $this->booking->setStatus(BookingStatus::Confirmed);

        $this->expectExceptionObject(ReviewRefused::notCompleted());
        $this->submit($this->passenger, ReviewDirection::PassengerToDriver, 4);
    }

    public function testLaMoyenneDuConducteurNeCompteQueLesAvisDeSesPassagers(): void
    {
        $other = $this->completedBooking($this->driver, UserFactory::createOne());
        $this->submit($this->passenger, ReviewDirection::PassengerToDriver, 4);
        $this->submit($other->getPassenger(), ReviewDirection::PassengerToDriver, 5, null, $other);
        $this->submit($this->driver, ReviewDirection::DriverToPassenger, 1);
        $lonely = UserFactory::createOne();

        $ratings = self::getContainer()->get(ReviewRepository::class)->driverRatings([$this->driver, $this->passenger, $lonely]);

        self::assertSame([(int) $this->driver->getId() => ['average' => 4.5, 'count' => 2]], $ratings);
    }

    private function submit(User $author, ReviewDirection $direction, ?int $rating, ?string $comment = null, ?Booking $booking = null): \App\Entity\Review
    {
        return self::getContainer()->get(SubmitReview::class)($author, $booking ?? $this->booking, $direction, new ReviewData($rating, $comment));
    }

    private function completedBooking(User $driver, User $passenger): Booking
    {
        $trip = TripFactory::new()
            ->through([CityFactory::createOne(), CityFactory::createOne()], new \DateTimeImmutable('2026-12-01 08:00:00+00:00'))
            ->create(['vehicle' => VehicleFactory::createOne(['owner' => $driver])]);

        return BookingFactory::createOne(['trip' => $trip, 'passenger' => $passenger, 'status' => BookingStatus::Completed]);
    }
}
