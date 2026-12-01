<?php

namespace App\Domain\Trip;

use App\Entity\Trip;

/**
 * US-29 : prépare la carte d'un trajet. Une ville sans position est ignorée ; sans deux étapes placées,
 * pas de carte. Un tracé absent, vide ou illisible donne null (lignes droites en pointillé).
 */
final class TripMapReader
{
    public function read(Trip $trip): ?TripMapView
    {
        $stops = [];
        $all = $trip->getStops();
        $last = \count($all) - 1;
        foreach ($all as $i => $stop) {
            $city = $stop->getCity();
            if (null === $city->getLatitude() || null === $city->getLongitude()) {
                continue;
            }
            $role = match ($i) {
                0 => MapStop::ORIGIN,
                $last => MapStop::DESTINATION,
                default => MapStop::STOP,
            };
            $stops[] = new MapStop($city->getName(), (float) $city->getLatitude(), (float) $city->getLongitude(), $role);
        }
        if (\count($stops) < 2) {
            return null;
        }

        $names = array_map(static fn ($stop): string => $stop->getCity()->getName(), $all);

        return new TripMapView('Carte du trajet '.implode(' → ', $names), $stops, self::route($trip->getRouteGeometry()));
    }

    /**
     * @return list<array{float, float}>|null
     */
    private static function route(?string $geometry): ?array
    {
        if (null === $geometry || '' === $geometry) {
            return null;
        }
        try {
            $points = json_decode($geometry, true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!\is_array($points)) {
            return null;
        }

        $route = [];
        foreach ($points as $point) {
            if (!\is_array($point) || !is_numeric($point[0] ?? null) || !is_numeric($point[1] ?? null)) {
                return null;
            }
            $route[] = [(float) $point[0], (float) $point[1]];
        }

        return \count($route) >= 2 ? $route : null;
    }
}
