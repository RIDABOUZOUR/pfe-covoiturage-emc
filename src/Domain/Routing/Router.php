<?php

namespace App\Domain\Routing;

use App\Domain\Geography\GeoPoint;

/**
 * US-28 : itinéraire par la route entre deux points (diagramme 03, RoutingClient).
 */
interface Router
{
    /**
     * @return RouteLeg|null null s'il n'existe pas d'itinéraire routier entre les deux points
     *
     * @throws RoutingUnavailable si le service ne répond pas
     */
    public function route(GeoPoint $from, GeoPoint $to): ?RouteLeg;
}
