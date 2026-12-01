<?php

namespace App\Domain\Routing;

use App\Domain\Geography\GeoPoint;
use App\Entity\City;

/**
 * US-28 : l'itinéraire de chaque tronçon d'une liste de villes ordonnée (étape i → étape i + 1).
 *
 * Un tronçon qui ne peut pas être calculé (service en panne, pas d'itinéraire, ville sans position) vaut null,
 * sans empêcher les autres. À appeler hors de toute transaction : chaque tronçon peut faire une demande HTTP.
 */
final readonly class RoutePlanner
{
    public function __construct(private Router $router)
    {
    }

    /**
     * @param list<City> $cities
     *
     * @return list<RouteLeg|null> un élément par tronçon, soit count($cities) - 1
     */
    public function legs(array $cities): array
    {
        $legs = [];
        for ($i = 1, $count = \count($cities); $i < $count; ++$i) {
            $from = self::point($cities[$i - 1]);
            $to = self::point($cities[$i]);
            try {
                $legs[] = null === $from || null === $to ? null : $this->router->route($from, $to);
            } catch (RoutingUnavailable) {
                $legs[] = null;
            }
        }

        return $legs;
    }

    private static function point(City $city): ?GeoPoint
    {
        $lat = $city->getLatitude();
        $lng = $city->getLongitude();

        return null === $lat || null === $lng ? null : new GeoPoint($lat, $lng, $city->getName());
    }
}
