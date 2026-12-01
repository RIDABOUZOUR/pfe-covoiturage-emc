<?php

namespace App\Tests\Unit\Domain\Trip;

use App\Domain\Trip\InvalidPortion;
use App\Domain\Trip\PortionQuoter;
use App\Domain\Trip\SegmentPricer;
use App\Domain\Trip\TripStatus;
use App\Entity\City;
use App\Entity\Trip;
use App\Entity\TripSegment;
use App\Entity\User;
use App\Entity\Vehicle;
use PHPUnit\Framework\TestCase;

/**
 * US-13 / US-14 : prix et places restantes d'une portion, montées proposables.
 */
final class PortionQuoterTest extends TestCase
{
    private PortionQuoter $quoter;

    protected function setUp(): void
    {
        $this->quoter = new PortionQuoter(new SegmentPricer());
    }

    public function testLePrixEstLaSommeDesTronconsDeLaPortion(): void
    {
        $quote = $this->quoter->quote(self::trip(), 1, 3);

        self::assertSame(26_500, $quote->priceCents, '95 + 170 DH');
        self::assertSame('Essaouira', $quote->boarding->getCity()->getName());
        self::assertSame('Casablanca', $quote->alighting->getCity()->getName());
    }

    public function testLeTotalEstLePrixMultiplieParLesPlaces(): void
    {
        $quote = $this->quoter->quote(self::trip(), 1, 3, 2);

        self::assertSame(53_000, $quote->totalCents);
        self::assertSame(2, $quote->seats);
    }

    public function testLesPlacesRestantesSontLeMinimumSurLaPortion(): void
    {
        $trip = self::trip();
        self::book($trip->getSegments()[0], 3); // Agadir → Essaouira complet, hors portion
        self::book($trip->getSegments()[2], 2); // Safi → Casablanca : 1 place libre

        self::assertSame(3, $this->quoter->quote($trip, 1, 2)->freeSeats);
        self::assertSame(1, $this->quoter->quote($trip, 1, 3)->freeSeats);
        self::assertTrue($this->quoter->quote($trip, 1, 3, 1)->hasEnoughSeats());
        self::assertFalse($this->quoter->quote($trip, 1, 3, 2)->hasEnoughSeats());
        self::assertSame(0, $this->quoter->quote($trip, 0, 3)->freeSeats);
    }

    public function testUnePortionInverseeEstRefusee(): void
    {
        $this->expectException(InvalidPortion::class);
        $this->quoter->quote(self::trip(), 2, 1);
    }

    public function testOnNeMontePasALaDerniereEtapeNiAUneEtapePassee(): void
    {
        $trip = self::trip(); // Agadir 08:00, Essaouira 10:00, Safi 12:00, Casablanca 14:00

        self::assertSame([0, 1, 2], $this->quoter->boardingOptions($trip, new \DateTimeImmutable('2026-12-02 07:00:00+00:00')));
        self::assertSame([2], $this->quoter->boardingOptions($trip, new \DateTimeImmutable('2026-12-02 10:00:00+00:00')));
        self::assertSame([], $this->quoter->boardingOptions($trip, new \DateTimeImmutable('2026-12-02 12:30:00+00:00')));
    }

    public function testOnNeMontePasDansUnTrajetAnnule(): void
    {
        $trip = self::trip();
        $trip->setStatus(TripStatus::Cancelled);

        self::assertSame([], $this->quoter->boardingOptions($trip, new \DateTimeImmutable('2026-12-02 07:00:00+00:00')));
    }

    /** Agadir 08:00 → Essaouira 10:00 → Safi 12:00 → Casablanca 14:00, 125/95/170 DH, 3 places. */
    private static function trip(): Trip
    {
        $driver = new User('youssef@example.test', 'hash', 'Youssef', 'Alaoui', '+212600000001', new \DateTimeImmutable());
        $trip = new Trip($driver, new Vehicle($driver, 'Dacia', 'Logan', 'Blanc', '12345-A-1', 4), 3, new \DateTimeImmutable());
        $trip->addStop(self::city('Agadir'), new \DateTimeImmutable('2026-12-02 08:00:00+00:00'));
        $trip->addStop(self::city('Essaouira'), new \DateTimeImmutable('2026-12-02 10:00:00+00:00'), 12_500);
        $trip->addStop(self::city('Safi'), new \DateTimeImmutable('2026-12-02 12:00:00+00:00'), 9_500);
        $trip->addStop(self::city('Casablanca'), new \DateTimeImmutable('2026-12-02 14:00:00+00:00'), 17_000);

        return $trip;
    }

    private static function city(string $name): City
    {
        $city = new City();
        $city->setName($name);

        return $city;
    }

    private static function book(TripSegment $segment, int $seats): void
    {
        new \ReflectionProperty(TripSegment::class, 'seatsBooked')->setValue($segment, $seats);
    }
}
