<?php

namespace App\Tests\Unit\Entity;

use App\Entity\City;
use App\Entity\Trip;
use App\Entity\TripSegment;
use App\Entity\User;
use App\Entity\Vehicle;
use PHPUnit\Framework\TestCase;

/**
 * US-15 / US-18 : un tronçon ne vend jamais plus de places qu'il n'en a ; US-22 : il ne rend que des places occupées.
 */
final class TripSegmentReserveTest extends TestCase
{
    public function testReserverOccupeDesPlacesSurLeTroncon(): void
    {
        $segment = $this->segment(capacity: 3);

        $segment->reserve(2);

        self::assertSame(2, $segment->getSeatsBooked());
        self::assertSame(1, $segment->getFreeSeats());
    }

    public function testOnNeReservePasAuDelaDesPlacesLibres(): void
    {
        $segment = $this->segment(capacity: 3);
        $segment->reserve(2);

        $this->expectException(\LogicException::class);
        $segment->reserve(2);
    }

    public function testRendreDesPlacesLesLibere(): void
    {
        $segment = $this->segment(capacity: 3);
        $segment->reserve(3);

        $segment->release(2);

        self::assertSame(1, $segment->getSeatsBooked());
        self::assertSame(2, $segment->getFreeSeats());
    }

    public function testOnNeRendPasPlusDePlacesQuIlNYEnADOccupees(): void
    {
        $segment = $this->segment(capacity: 3);
        $segment->reserve(1);

        $this->expectException(\LogicException::class);
        $segment->release(2);
    }

    private function segment(int $capacity): TripSegment
    {
        $trip = new Trip($this->createStub(User::class), $this->createStub(Vehicle::class), $capacity, new \DateTimeImmutable());
        $trip->addStop($this->createStub(City::class), new \DateTimeImmutable('2026-12-02 08:00'));
        $trip->addStop($this->createStub(City::class), new \DateTimeImmutable('2026-12-02 10:00'), 10_000);

        return $trip->getSegments()[0];
    }
}
