<?php

namespace App\Domain\Trip;

use App\Entity\Trip;

/**
 * Un résultat de recherche (US-13) : un trajet vu depuis la portion du passager.
 */
final readonly class TripMatch
{
    public function __construct(
        public Trip $trip,
        public PortionQuote $quote,
    ) {
    }
}
