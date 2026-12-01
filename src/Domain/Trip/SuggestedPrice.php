<?php

namespace App\Domain\Trip;

/**
 * US-28 : prix suggéré pour un tronçon, avec la distance et la durée de route d'où il vient.
 */
final readonly class SuggestedPrice
{
    public function __construct(
        public int $priceCents,
        public int $distanceM,
        public int $durationS,
    ) {
    }
}
