<?php

namespace App\Tests\Unit\Domain\Review;

use App\Domain\Booking\BookingStatus;
use App\Domain\Review\ReviewDirection;
use App\Domain\Review\ReviewPolicy;
use App\Domain\Review\ReviewRefused;
use App\Entity\Booking;
use App\Entity\City;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * US-24, US-25 : on note l'autre partie de sa réservation, une fois le trajet effectué, dans les 14 jours.
 */
final class ReviewPolicyTest extends TestCase
{
    /** Arrivée du trajet : 1er décembre à 14:00. */
    private const ARRIVAL = '2026-12-01 14:00:00+00:00';

    private User $driver;
    private User $passenger;

    protected function setUp(): void
    {
        $this->driver = $this->user(1);
        $this->passenger = $this->user(2);
    }

    /**
     * @return iterable<string, array{ReviewDirection}>
     */
    public static function directions(): iterable
    {
        yield 'le passager note le conducteur (US-24)' => [ReviewDirection::PassengerToDriver];
        yield 'le conducteur note son passager (US-25)' => [ReviewDirection::DriverToPassenger];
    }

    #[DataProvider('directions')]
    public function testUneReservationEffectueeSeNoteDansLaFenetre(ReviewDirection $direction): void
    {
        $author = ReviewDirection::PassengerToDriver === $direction ? $this->passenger : $this->driver;

        self::assertTrue(new ReviewPolicy()->allows($author, $this->booking(), $direction, new \DateTimeImmutable('2026-12-02 09:00:00+00:00')));
    }

    public function testQuatorzeJoursToutJusteEstEncoreAccepteUneSecondeDePlusNon(): void
    {
        $policy = new ReviewPolicy();

        self::assertTrue($policy->allows($this->passenger, $this->booking(), ReviewDirection::PassengerToDriver, new \DateTimeImmutable('2026-12-15 14:00:00+00:00')));
        $this->expectExceptionObject(ReviewRefused::tooLate());
        $policy->check($this->passenger, $this->booking(), ReviewDirection::PassengerToDriver, new \DateTimeImmutable('2026-12-15 14:00:01+00:00'));
    }

    /**
     * @return iterable<string, array{BookingStatus}>
     */
    public static function notCompleted(): iterable
    {
        yield 'confirmée, arrivée passée mais pas encore close' => [BookingStatus::Confirmed];
        yield 'annulée par le passager' => [BookingStatus::CancelledByPassenger];
        yield 'annulée par le conducteur' => [BookingStatus::CancelledByDriver];
    }

    #[DataProvider('notCompleted')]
    public function testUneReservationNonEffectueeNeSeNotePas(BookingStatus $status): void
    {
        $this->expectExceptionObject(ReviewRefused::notCompleted());

        new ReviewPolicy()->check($this->passenger, $this->booking($status), ReviewDirection::PassengerToDriver, new \DateTimeImmutable('2026-12-02 09:00:00+00:00'));
    }

    public function testUnAutrePassagerNeNotePasLeConducteurAuNomDeCetteReservation(): void
    {
        $this->expectExceptionObject(ReviewRefused::notYours());

        new ReviewPolicy()->check($this->user(3), $this->booking(), ReviewDirection::PassengerToDriver, new \DateTimeImmutable('2026-12-02 09:00:00+00:00'));
    }

    public function testUnPassagerNeNoteJamaisUnAutrePassager(): void
    {
        // Le seul sens qui vise un passager est réservé au conducteur.
        $this->expectExceptionObject(ReviewRefused::notYours());

        new ReviewPolicy()->check($this->user(3), $this->booking(), ReviewDirection::DriverToPassenger, new \DateTimeImmutable('2026-12-02 09:00:00+00:00'));
    }

    public function testUnConducteurNeNotePasLePassagerDUnAutreTrajet(): void
    {
        $this->expectExceptionObject(ReviewRefused::notYours());

        new ReviewPolicy()->check($this->user(4), $this->booking(), ReviewDirection::DriverToPassenger, new \DateTimeImmutable('2026-12-02 09:00:00+00:00'));
    }

    public function testLePassagerNeNotePasDansLeSensDuConducteur(): void
    {
        $this->expectExceptionObject(ReviewRefused::notYours());

        new ReviewPolicy()->check($this->passenger, $this->booking(), ReviewDirection::DriverToPassenger, new \DateTimeImmutable('2026-12-02 09:00:00+00:00'));
    }

    private function booking(BookingStatus $status = BookingStatus::Completed): Booking
    {
        $arrival = new \DateTimeImmutable(self::ARRIVAL);
        $trip = new Trip($this->driver, $this->createStub(Vehicle::class), 3, $arrival->modify('-4 hours'));
        $from = $trip->addStop($this->createStub(City::class), $arrival->modify('-4 hours'));
        $to = $trip->addStop($this->createStub(City::class), $arrival, 10_000);
        $booking = new Booking('CV-AAAAAAAA', $trip, $this->passenger, $from, $to, 1, 10_000, 'key', $arrival->modify('-2 days'));
        $booking->setStatus($status);

        return $booking;
    }

    private function user(int $id): User
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn($id);

        return $user;
    }
}
