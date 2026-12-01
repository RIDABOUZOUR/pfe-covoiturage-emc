<?php

namespace App\Domain\Geography;

/**
 * US-27 : trouve la position d'une ville marocaine à partir de son nom.
 */
interface Geocoder
{
    /**
     * @return ?GeoPoint null si aucune ville de ce nom n'est trouvée au Maroc
     *
     * @throws GeocodingUnavailable si le service ne répond pas
     */
    public function geocode(string $cityName): ?GeoPoint;
}
