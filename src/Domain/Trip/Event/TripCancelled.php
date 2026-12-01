<?php

namespace App\Domain\Trip\Event;

use App\Entity\Trip;

/**
 * US-12 : le conducteur a annulé le trajet. Déclenché après l'enregistrement.
 *
 * US-31 : PassengerEmailListener prévient par email chaque passager remboursé, avec le motif éventuel.
 */
final readonly class TripCancelled
{
    public function __construct(public Trip $trip)
    {
    }
}
