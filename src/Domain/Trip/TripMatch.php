<?php

namespace App\Domain\Trip;

use App\Entity\Trip;
use App\Entity\TripStop;

/**
 * Un résultat de recherche (US-13) : un trajet vu depuis la portion du passager.
 */
final readonly class TripMatch
{
    public function __construct(
        public Trip $trip,
        public TripStop $boarding,
        public TripStop $alighting,
        /** Prix par place de la portion, en centimes. */
        public int $priceCents,
        /** Prix pour le nombre de places demandé, en centimes. */
        public int $totalCents,
        /** Places encore libres sur toute la portion. */
        public int $freeSeats,
    ) {
    }
}
