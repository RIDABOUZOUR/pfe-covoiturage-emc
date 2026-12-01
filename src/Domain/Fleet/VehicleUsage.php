<?php

namespace App\Domain\Fleet;

use App\Entity\Vehicle;

/**
 * Ce que les trajets disent d'un véhicule (US-07). Ce garde-fou protège la suppression et la réduction des places.
 *
 * Tant que les trajets n'existent pas, NoTripsYet répond « aucun trajet ». US-08 fournira l'implémentation
 * qui interroge trip / trip_segment.
 */
interface VehicleUsage
{
    /** Le véhicule est-il prévu pour un trajet dont le départ n'est pas encore passé ? */
    public function hasUpcomingTrip(Vehicle $vehicle): bool;

    /** Le plus grand nombre de places proposées sur un trajet à venir de ce véhicule, ou 0 s'il n'y en a pas. */
    public function maxSeatsOfferedOnUpcomingTrips(Vehicle $vehicle): int;
}
