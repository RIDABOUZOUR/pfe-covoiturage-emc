<?php

namespace App\Infrastructure\Routing;

use App\Domain\Geography\GeoPoint;
use App\Domain\Routing\RouteLeg;
use App\Domain\Routing\Router;
use App\Domain\Routing\RoutingUnavailable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * US-28 : interroge OSRM (profil voiture) pour un tronçon, avec un tracé simplifié en GeoJSON.
 *
 * Le cache et la limite d'une demande par seconde sont dans CachedRouter : ce client ne doit jamais être
 * appelé directement.
 */
final readonly class OsrmRouter implements Router
{
    public function __construct(
        #[Autowire(service: 'osrm.client')]
        private HttpClientInterface $client,
    ) {
    }

    public function route(GeoPoint $from, GeoPoint $to): ?RouteLeg
    {
        // OSRM attend longitude,latitude.
        $path = \sprintf('/route/v1/driving/%s,%s;%s,%s', $from->longitude, $from->latitude, $to->longitude, $to->latitude);
        try {
            $response = $this->client->request('GET', $path, [
                'query' => ['overview' => 'simplified', 'geometries' => 'geojson', 'steps' => 'false'],
            ]);
            // OSRM répond 400 avec code « NoRoute » quand il n'y a pas d'itinéraire : ce n'est pas une panne.
            $data = $response->toArray(false);
            $status = $response->getStatusCode();
        } catch (ExceptionInterface $e) {
            throw new RoutingUnavailable($e);
        }

        $code = $data['code'] ?? null;
        if (\in_array($code, ['NoRoute', 'NoSegment'], true)) {
            return null;
        }
        $route = $data['routes'][0] ?? null;
        if ('Ok' !== $code || $status >= 300 || !\is_array($route)
            || !is_numeric($route['distance'] ?? null) || !is_numeric($route['duration'] ?? null)) {
            throw new RoutingUnavailable();
        }

        return new RouteLeg((int) round((float) $route['distance']), (int) round((float) $route['duration']), self::geometry($route['geometry']['coordinates'] ?? []));
    }

    /**
     * @return list<array{float, float}>
     */
    private static function geometry(mixed $coordinates): array
    {
        if (!\is_array($coordinates)) {
            return [];
        }
        $points = [];
        foreach ($coordinates as $point) {
            if (\is_array($point) && is_numeric($point[0] ?? null) && is_numeric($point[1] ?? null)) {
                $points[] = [round((float) $point[0], 6), round((float) $point[1], 6)];
            }
        }

        return $points;
    }
}
