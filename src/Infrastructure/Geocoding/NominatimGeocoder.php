<?php

namespace App\Infrastructure\Geocoding;

use App\Domain\Geography\Geocoder;
use App\Domain\Geography\GeocodingUnavailable;
use App\Domain\Geography\GeoPoint;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * US-27 : interroge Nominatim (OpenStreetMap), une ville marocaine, un seul résultat.
 *
 * L'application s'identifie par son User-Agent (NOMINATIM_USER_AGENT). Le cache et la limite d'une demande
 * par seconde sont dans CachedGeocoder : ce client ne doit jamais être appelé directement.
 */
final readonly class NominatimGeocoder implements Geocoder
{
    public function __construct(
        #[Autowire(service: 'nominatim.client')]
        private HttpClientInterface $client,
    ) {
    }

    public function geocode(string $cityName): ?GeoPoint
    {
        try {
            $results = $this->client->request('GET', '/search', [
                'query' => [
                    'q' => $cityName,
                    'countrycodes' => 'ma',
                    'format' => 'jsonv2',
                    'limit' => 1,
                    'accept-language' => 'fr',
                ],
            ])->toArray();
        } catch (ExceptionInterface $e) {
            throw new GeocodingUnavailable($e);
        }

        $first = $results[0] ?? null;
        if (!\is_array($first) || !isset($first['lat'], $first['lon']) || !is_numeric($first['lat']) || !is_numeric($first['lon'])) {
            return null;
        }
        $point = new GeoPoint($first['lat'], $first['lon'], \is_string($first['display_name'] ?? null) ? $first['display_name'] : $cityName);

        return $point->isInMorocco() ? $point : null;
    }
}
