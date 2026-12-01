<?php

namespace App\Domain\Trip;

use App\Domain\Fleet\VehicleUsage;
use App\Entity\Vehicle;
use App\Repository\TripRepository;
use Psr\Clock\ClockInterface;

/**
 * Le garde-fou des véhicules (US-07), branché sur les trajets (US-08).
 *
 * « À venir » = publié et pas encore arrivé : un trajet en cours bloque aussi la suppression du véhicule.
 */
final readonly class TripsUsingVehicle implements VehicleUsage
{
    public function __construct(
        private TripRepository $trips,
        private ClockInterface $clock,
    ) {
    }

    public function hasUpcomingTrip(Vehicle $vehicle): bool
    {
        return [] !== $this->trips->seatsOnUnfinishedTrips($vehicle, $this->clock->now());
    }

    public function maxSeatsOfferedOnUpcomingTrips(Vehicle $vehicle): int
    {
        return max([0, ...$this->trips->seatsOnUnfinishedTrips($vehicle, $this->clock->now())]);
    }

    public function hasAnyTrip(Vehicle $vehicle): bool
    {
        return $this->trips->vehicleHasAnyTrip($vehicle);
    }
}
