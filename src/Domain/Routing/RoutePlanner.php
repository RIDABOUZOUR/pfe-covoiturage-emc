<?php

namespace App\Domain\Routing;

use App\Domain\Geography\GeoPoint;
use App\Entity\City;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * US-28 : l'itinéraire de chaque tronçon d'une liste de villes ordonnée (étape i → étape i + 1).
 *
 * US-30 : un tronçon qui ne peut pas être calculé (service en panne, pas d'itinéraire, erreur inattendue) est
 * estimé à vol d'oiseau × 1,3 ; il ne vaut null que si une ville n'a pas de position. Une panne ne bloque donc
 * jamais la publication ni la suggestion de prix. À appeler hors de toute transaction : chaque tronçon peut
 * faire une demande HTTP.
 */
final readonly class RoutePlanner
{
    public function __construct(
        private Router $router,
        private DistanceEstimator $estimator = new DistanceEstimator(),
        private LoggerInterface $logger = new NullLogger(),
    ) {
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
            $legs[] = null === $from || null === $to ? null : $this->leg($from, $to);
        }

        return $legs;
    }

    private function leg(GeoPoint $from, GeoPoint $to): RouteLeg
    {
        try {
            $leg = $this->router->route($from, $to);
        } catch (RoutingUnavailable) {
            $leg = null;
        } catch (\Throwable $e) {
            // Ceinture de sécurité : une erreur inattendue (cache, base) ne doit jamais faire une page d'erreur.
            $this->logger->error('Calcul d\'itinéraire impossible {from} → {to} : {error}', ['from' => $from->displayName, 'to' => $to->displayName, 'error' => $e->getMessage(), 'exception' => $e]);
            $leg = null;
        }

        return $leg ?? $this->estimator->estimate($from, $to);
    }

    private static function point(City $city): ?GeoPoint
    {
        $lat = $city->getLatitude();
        $lng = $city->getLongitude();

        return null === $lat || null === $lng ? null : new GeoPoint($lat, $lng, $city->getName());
    }
}
