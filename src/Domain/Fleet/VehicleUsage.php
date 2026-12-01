<?php

namespace App\Domain\Fleet;

use App\Entity\Vehicle;

/**
 * Ce que les trajets disent d'un véhicule (US-07). Ce garde-fou protège la suppression et la réduction des places.
 *
 * Implémenté par App\Domain\Trip\TripsUsingVehicle (US-08). Un trajet « à venir » est un trajet publié
 * dont l'arrivée n'est pas encore passée : un trajet en cours compte aussi.
 */
interface VehicleUsage
{
    /** Le véhicule est-il prévu pour un trajet dont le départ n'est pas encore passé ? */
    public function hasUpcomingTrip(Vehicle $vehicle): bool;

    /** Le plus grand nombre de places proposées sur un trajet à venir de ce véhicule, ou 0 s'il n'y en a pas. */
    public function maxSeatsOfferedOnUpcomingTrips(Vehicle $vehicle): int;

    /** Le véhicule a-t-il servi à au moins un trajet, quel que soit son statut ? Il est alors archivé, pas effacé. */
    public function hasAnyTrip(Vehicle $vehicle): bool;
}
