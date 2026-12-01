<?php

namespace App\Domain\Trip;

/**
 * US-29 : ce que la carte d'un trajet affiche, sans l'entité. Le tracé est null quand il n'a pas été calculé :
 * la carte relie alors les étapes en ligne droite.
 */
final readonly class TripMapView
{
    /**
     * @param list<MapStop>                  $stops
     * @param list<array{float, float}>|null $route points [longitude, latitude], comme en GeoJSON
     */
    public function __construct(
        public string $label,
        public array $stops,
        public ?array $route,
    ) {
    }

    public function hasRoute(): bool
    {
        return null !== $this->route;
    }

    /**
     * @return list<array{name: string, lat: float, lng: float, role: string}>
     */
    public function stopsData(): array
    {
        return array_map(static fn (MapStop $stop): array => $stop->toArray(), $this->stops);
    }
}
