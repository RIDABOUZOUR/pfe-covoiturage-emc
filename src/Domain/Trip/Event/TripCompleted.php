<?php

namespace App\Domain\Trip\Event;

use App\Entity\Trip;

/**
 * US-23 : le trajet vient d'être clos, sa dernière étape est passée. Déclenché après l'enregistrement, une seule
 * fois par trajet. Les avis (US-24) et les emails pourront s'y abonner.
 */
final readonly class TripCompleted
{
    public function __construct(public Trip $trip)
    {
    }
}
