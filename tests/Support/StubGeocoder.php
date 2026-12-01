<?php

namespace App\Tests\Support;

use App\Domain\Geography\Geocoder;
use App\Domain\Geography\GeocodingUnavailable;
use App\Domain\Geography\GeoPoint;

/**
 * Faux Geocoder (US-27) : toujours la même réponse, et la liste des noms demandés.
 */
final class StubGeocoder implements Geocoder
{
    /** @var list<string> */
    public array $queries = [];

    public function __construct(private readonly GeoPoint|GeocodingUnavailable|null $answer)
    {
    }

    public function geocode(string $cityName): ?GeoPoint
    {
        $this->queries[] = $cityName;
        if ($this->answer instanceof GeocodingUnavailable) {
            throw $this->answer;
        }

        return $this->answer;
    }
}
