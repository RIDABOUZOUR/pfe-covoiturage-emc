<?php

namespace App\Tests\Support;

use App\Domain\Fleet\VehicleUsage;
use App\Entity\Vehicle;

/**
 * Simule l'usage d'un véhicule par des trajets, pour tester les services de la flotte sans créer de trajets.
 */
final class StubVehicleUsage implements VehicleUsage
{
    public function __construct(private readonly int $offeredSeats, private readonly bool $hasAnyTrip = false)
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

    public function hasAnyTrip(Vehicle $vehicle): bool
    {
        return $this->hasAnyTrip || $this->offeredSeats > 0;
    }
}
