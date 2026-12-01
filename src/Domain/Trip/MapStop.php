<?php

namespace App\Domain\Trip;

/**
 * US-29 : une étape placée sur la carte. Le rôle sert au style du repère (départ et arrivée pleins).
 */
final readonly class MapStop
{
    public const ORIGIN = 'origin';
    public const STOP = 'stop';
    public const DESTINATION = 'destination';

    public function __construct(
        public string $name,
        public float $latitude,
        public float $longitude,
        public string $role,
    ) {
    }

    /**
     * @return array{name: string, lat: float, lng: float, role: string}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'lat' => $this->latitude, 'lng' => $this->longitude, 'role' => $this->role];
    }
}
