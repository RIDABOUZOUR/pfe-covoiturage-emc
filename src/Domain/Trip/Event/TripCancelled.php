<?php

namespace App\Domain\Trip\Event;

use App\Entity\Trip;

/**
 * US-12 : le conducteur a annulé le trajet. Déclenché après l'enregistrement.
 *
 * US-15 y abonnera l'envoi d'un email à chaque passager, avec le motif éventuel.
 */
final readonly class TripCancelled
{
    public function __construct(public Trip $trip)
    {
    }
}
