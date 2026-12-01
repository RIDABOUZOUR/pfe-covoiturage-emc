<?php

namespace App\Tests\Integration\Repository;

use App\Domain\Account\PublicProfileReader;
use App\Domain\Booking\BookingStatus;
use App\Domain\Review\ReviewDirection;
use App\Domain\Trip\TripStatus;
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
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-26 : les chiffres du profil public, calculés séparément comme conducteur et comme passager.
 */
final class PublicProfileTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const NOW = '2026-12-01 10:00:00+00:00';

    private User $member;

    protected function setUp(): void
    {
        self::bootKernel();
        static::mockTime(self::NOW);
        $this->member = UserFactory::createOne();
    }

    public function testLesTrajetsEffectuesCommeConducteurSuiventLaDefinitionDeLAffichage(): void
    {
        $this->trip($this->member, '-3 days', TripStatus::Completed);
        $this->trip($this->member, '-2 days'); // publié, arrivé, pas encore clos
        $this->trip($this->member, '-1 hour'); // en cours
        $this->trip($this->member, '+1 day');
        $this->trip($this->member, '-5 days', TripStatus::Cancelled);

        $profile = $this->read();

        self::assertSame(2, $profile->tripsAsDriver);
        self::assertSame(1, $profile->cancelledAsDriver);
        self::assertTrue($profile->isDriver);
    }

    public function testLesTrajetsEffectuesCommePassagerComptentLesReservations(): void
    {
        $driver = UserFactory::createOne();
        BookingFactory::createOne(['passenger' => $this->member, 'trip' => $this->trip($driver, '-3 days', TripStatus::Completed), 'status' => BookingStatus::Completed]);
        BookingFactory::createOne(['passenger' => $this->member, 'trip' => $this->trip($driver, '-2 days')]); // descente passée, pas encore close
        BookingFactory::createOne(['passenger' => $this->member, 'trip' => $this->trip($driver, '-4 days'), 'status' => BookingStatus::CancelledByPassenger]);
        BookingFactory::createOne(['passenger' => $this->member, 'trip' => $this->trip($driver, '+1 day')]);

        $profile = $this->read();

        self::assertSame(2, $profile->tripsAsPassenger);
        self::assertSame(0, $profile->tripsAsDriver);
        self::assertFalse($profile->isDriver);
    }

    public function testLesNotesCommeConducteurEtCommePassagerSontSeparees(): void
    {
        $other = UserFactory::createOne();
        $asDriver = BookingFactory::createOne(['trip' => $this->trip($this->member, '-3 days', TripStatus::Completed), 'status' => BookingStatus::Completed]);
        $asPassenger = BookingFactory::createOne(['passenger' => $this->member, 'trip' => $this->trip($other, '-3 days', TripStatus::Completed), 'status' => BookingStatus::Completed]);
        $this->review($asDriver, ReviewDirection::PassengerToDriver, 4);
        $this->review($asPassenger, ReviewDirection::DriverToPassenger, 2);
        $this->review($asPassenger, ReviewDirection::PassengerToDriver, 5); // laissé par le membre : ne compte pas pour lui

        $profile = $this->read();

        self::assertSame(['average' => 4.0, 'count' => 1], $profile->driverRating);
        self::assertSame(['average' => 2.0, 'count' => 1], $profile->passengerRating);
    }

    public function testUnMembreSansAvisNAPasDeNote(): void
    {
        $profile = $this->read();

        self::assertNull($profile->driverRating);
        self::assertNull($profile->passengerRating);
    }

    public function testLesAvisRecusVontDuPlusRecentAuPlusAncienEtSontPagines(): void
    {
        $other = UserFactory::createOne();
        $ids = [];
        for ($i = 1; $i <= 11; ++$i) {
            $booking = BookingFactory::createOne(['trip' => $this->trip($this->member, "-{$i} days", TripStatus::Completed), 'status' => BookingStatus::Completed]);
            $ids[] = $this->review($booking, ReviewDirection::PassengerToDriver, 3, "-{$i} days");
        }
        $left = BookingFactory::createOne(['passenger' => $this->member, 'trip' => $this->trip($other, '-1 day', TripStatus::Completed), 'status' => BookingStatus::Completed]);
        $this->review($left, ReviewDirection::PassengerToDriver, 1); // laissé, pas reçu

        $repository = self::getContainer()->get(ReviewRepository::class);
        $first = $repository->findReceived($this->member, 1, 10);

        self::assertSame(11, $repository->countReceived($this->member));
        self::assertSame(\array_slice($ids, 0, 10), array_map(static fn (Review $r): ?int => $r->getId(), $first));
        self::assertCount(1, $repository->findReceived($this->member, 2, 10));
    }

    private function read(): \App\Domain\Account\PublicProfile
    {
        return self::getContainer()->get(PublicProfileReader::class)->read($this->member, new \DateTimeImmutable(self::NOW));
    }

    private function trip(User $driver, string $offset, TripStatus $status = TripStatus::Published): Trip
    {
        return TripFactory::new()
            ->through([CityFactory::createOne(), CityFactory::createOne()], new \DateTimeImmutable(self::NOW)->modify($offset))
            ->create(['vehicle' => VehicleFactory::createOne(['owner' => $driver]), 'status' => $status]);
    }

    private function review(Booking $booking, ReviewDirection $direction, int $rating, string $when = '-1 hour'): ?int
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $review = new Review($booking, $direction, $rating, null, new \DateTimeImmutable(self::NOW)->modify($when));
        $entityManager->persist($review);
        $entityManager->flush();

        return $review->getId();
    }
}
