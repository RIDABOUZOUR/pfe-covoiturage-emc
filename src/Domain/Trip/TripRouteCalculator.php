<?php

namespace App\Domain\Trip;

use App\Domain\Routing\RouteLeg;
use App\Domain\Routing\RoutePlanner;
use App\Entity\City;
use App\Entity\Trip;

/**
 * US-28 : distance et durée d'un trajet, enregistrées à la publication (US-08) et à la modification (US-11).
 *
 * En deux temps, pour ne jamais faire de demande HTTP sous le verrou du trajet :
 * 1. legsFor(), avant la transaction : l'itinéraire de chaque tronçon (le plus souvent déjà en cache, grâce au
 *    bouton « Suggérer les prix ») ;
 * 2. apply(), dans la transaction : distance de chaque tronçon, sommes sur le trajet, tracés mis bout à bout.
 *
 * Si un seul tronçon manque, rien n'est enregistré : le trajet est publié sans distance (US-30 l'estimera).
 */
final readonly class TripRouteCalculator
{
    public function __construct(private RoutePlanner $planner)
    {
    }

    /**
     * @return list<RouteLeg>|null un itinéraire par tronçon, ou null si l'un d'eux n'a pas pu être calculé
     */
    public function legsFor(TripData $data): ?array
    {
        $cities = [];
        foreach ($data->stops as $stop) {
            if (null === $stop->city) {
                return null;
            }
            $cities[] = $stop->city;
        }

        return $this->legsForCities($cities);
    }

    /**
     * @param list<City> $cities
     *
     * @return list<RouteLeg>|null
     */
    public function legsForCities(array $cities): ?array
    {
        if (\count($cities) < 2) {
            return null;
        }

        $legs = [];
        foreach ($this->planner->legs($cities) as $leg) {
            if (null === $leg) {
                return null;
            }
            $legs[] = $leg;
        }

        return $legs;
    }

    /**
     * @param list<RouteLeg>|null $legs
     */
    public function apply(Trip $trip, ?array $legs): void
    {
        $segments = $trip->getSegments();
        if (null === $legs || \count($legs) !== \count($segments)) {
            foreach ($segments as $segment) {
                $segment->setDistanceM(null);
            }
            $trip->setRoute(null, null, null);

            return;
        }

        $distance = 0;
        $duration = 0;
        $geometry = [];
        foreach ($segments as $i => $segment) {
            $leg = $legs[$i];
            $segment->setDistanceM($leg->distanceM);
            $distance += $leg->distanceM;
            $duration += $leg->durationS;
            // Le dernier point d'un tronçon est le premier du suivant : on ne le garde qu'une fois.
            $points = $leg->geometry;
            if ([] !== $geometry && [] !== $points && end($geometry) === $points[0]) {
                array_shift($points);
            }
            array_push($geometry, ...$points);
        }
        $trip->setRoute($distance, $duration, json_encode($geometry, \JSON_THROW_ON_ERROR));
    }
}
