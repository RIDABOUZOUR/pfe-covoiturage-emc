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
 * Un tronçon que le service n'a pas pu calculer est estimé à vol d'oiseau × 1,3 (US-30) : la distance est alors
 * marquée estimée, sans durée ni tracé. Seule une ville sans position laisse le trajet sans distance.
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
        $estimated = false;
        $geometry = [];
        foreach ($segments as $i => $segment) {
            $leg = $legs[$i];
            $segment->setDistanceM($leg->distanceM, $leg->estimated);
            $distance += $leg->distanceM;
            $duration += $leg->durationS ?? 0;
            $estimated = $estimated || $leg->estimated;
            // Le dernier point d'un tronçon est le premier du suivant : on ne le garde qu'une fois.
            $points = $leg->geometry;
            if ([] !== $geometry && [] !== $points && end($geometry) === $points[0]) {
                array_shift($points);
            }
            array_push($geometry, ...$points);
        }

        // US-30 : un seul tronçon estimé suffit : pas de durée ni de tracé (la carte relie les étapes en ligne droite).
        $trip->setRoute($distance, $estimated ? null : $duration, $estimated ? null : json_encode($geometry, \JSON_THROW_ON_ERROR), $estimated);
    }
}
