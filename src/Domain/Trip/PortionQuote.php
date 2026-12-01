<?php

namespace App\Domain\Trip;

use App\Entity\TripStop;

/**
 * Prix et places d'une portion de trajet, de la montée à la descente (US-13, US-14).
 */
final readonly class PortionQuote
{
    public function __construct(
        public TripStop $boarding,
        public TripStop $alighting,
        /** Prix par place, en centimes. */
        public int $priceCents,
        /** Prix pour le nombre de places demandé, en centimes. */
        public int $totalCents,
        /** Nombre de places demandé. */
        public int $seats,
        /** Places encore libres sur toute la portion : le minimum sur les tronçons couverts. */
        public int $freeSeats,
    ) {
    }

    public function hasEnoughSeats(): bool
    {
        return $this->freeSeats >= $this->seats;
    }
}
