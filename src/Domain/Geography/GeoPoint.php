<?php

namespace App\Domain\Geography;

use App\Entity\City;

/**
 * US-27 : position trouvée pour une ville, en degrés décimaux à 6 décimales (comme City), et le lieu reconnu.
 */
final readonly class GeoPoint
{
    public string $latitude;
    public string $longitude;

    public function __construct(float|string $latitude, float|string $longitude, public string $displayName)
    {
        $this->latitude = number_format((float) $latitude, 6, '.', '');
        $this->longitude = number_format((float) $longitude, 6, '.', '');
    }

    /** Dans les bornes acceptées pour une ville marocaine (US-05). */
    public function isInMorocco(): bool
    {
        $lat = (float) $this->latitude;
        $lng = (float) $this->longitude;

        return $lat >= City::MIN_LATITUDE && $lat <= City::MAX_LATITUDE
            && $lng >= City::MIN_LONGITUDE && $lng <= City::MAX_LONGITUDE;
    }
}
