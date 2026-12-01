<?php

namespace App\Domain\Routing;

use App\Domain\Geography\GeoPoint;

/**
 * US-30 : distance de secours quand l'itinéraire routier ne peut pas être calculé :
 * la distance à vol d'oiseau (formule de haversine) × 1,3, en mètres.
 */
final class DistanceEstimator
{
    /** Rapport moyen entre la route et le vol d'oiseau (PLAN.md, US-30). */
    public const ROAD_FACTOR = 1.3;

    /** Rayon terrestre moyen, en mètres. */
    private const EARTH_RADIUS_M = 6_371_008.8;

    public function crowFliesM(GeoPoint $from, GeoPoint $to): float
    {
        $lat1 = deg2rad((float) $from->latitude);
        $lat2 = deg2rad((float) $to->latitude);
        $dLat = $lat2 - $lat1;
        $dLng = deg2rad((float) $to->longitude - (float) $from->longitude);

        $a = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * asin(min(1.0, sqrt($a)));
    }

    public function estimateM(GeoPoint $from, GeoPoint $to): int
    {
        return (int) round($this->crowFliesM($from, $to) * self::ROAD_FACTOR);
    }

    public function estimate(GeoPoint $from, GeoPoint $to): RouteLeg
    {
        return RouteLeg::estimated($this->estimateM($from, $to));
    }
}
