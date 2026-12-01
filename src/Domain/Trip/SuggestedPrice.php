<?php

namespace App\Domain\Trip;

/**
 * US-28 : prix suggéré pour un tronçon, avec la distance et la durée de route d'où il vient.
 * US-30 : sur une distance estimée à vol d'oiseau, pas de durée.
 */
final readonly class SuggestedPrice
{
    public function __construct(
        public int $priceCents,
        public int $distanceM,
        public ?int $durationS,
        public bool $estimated = false,
    ) {
    }
}
