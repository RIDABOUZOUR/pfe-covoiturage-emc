<?php

namespace App\Tests\Support;

use App\Domain\Fleet\VehicleUsage;
use App\Entity\Vehicle;

/**
 * Simule un véhicule prévu pour un trajet à venir, en attendant les vrais trajets (US-08).
 */
final class StubVehicleUsage implements VehicleUsage
{
    public function __construct(private readonly int $offeredSeats)
    {
    }

    public function hasUpcomingTrip(Vehicle $vehicle): bool
    {
        return $this->offeredSeats > 0;
    }

    public function maxSeatsOfferedOnUpcomingTrips(Vehicle $vehicle): int
    {
        return $this->offeredSeats;
    }
}
