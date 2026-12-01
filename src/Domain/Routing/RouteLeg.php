<?php

namespace App\Domain\Routing;

/**
 * US-28 : itinéraire routier entre deux villes consécutives d'un trajet (un tronçon).
 * Le tracé est une liste de points [longitude, latitude], comme en GeoJSON, pour la carte d'US-29.
 */
final readonly class RouteLeg
{
    /**
     * @param list<array{float, float}> $geometry
     */
    public function __construct(
        public int $distanceM,
        public int $durationS,
        public array $geometry = [],
    ) {
    }
}
