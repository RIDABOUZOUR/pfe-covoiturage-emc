<?php

namespace App\Domain\Fleet;

use App\Entity\Vehicle;

/**
 * Implémentation provisoire de VehicleUsage : sans entité Trip, aucun véhicule n'est prévu pour un trajet.
 *
 * À remplacer en US-08 par une requête sur les trajets à venir. Supprimer alors cette classe.
 */
final class NoTripsYet implements VehicleUsage
{
    public function hasUpcomingTrip(Vehicle $vehicle): bool
    {
        return false;
    }

    public function maxSeatsOfferedOnUpcomingTrips(Vehicle $vehicle): int
    {
        return 0;
    }
}
