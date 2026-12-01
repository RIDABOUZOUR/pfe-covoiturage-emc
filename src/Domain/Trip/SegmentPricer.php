<?php

namespace App\Domain\Trip;

use App\Entity\Trip;

/**
 * Prix par place d'une portion de trajet (US-09) : la somme des prix des tronçons qu'elle couvre.
 *
 * Une portion de l'étape i à l'étape j couvre les tronçons i..j-1. Comme le prix est une somme,
 * prix(a, c) = prix(a, b) + prix(b, c) : réserver en deux morceaux ne coûte jamais moins cher.
 */
final class SegmentPricer
{
    /**
     * @throws InvalidPortion si la montée n'est pas avant la descente ou sort du trajet
     */
    public function priceFor(Trip $trip, int $from, int $to): int
    {
        $last = \count($trip->getStops()) - 1;
        if ($from < 0 || $to > $last || $from >= $to) {
            throw new InvalidPortion($from, $to, $last);
        }

        $price = 0;
        foreach ($trip->getSegments() as $segment) {
            if ($segment->getPosition() >= $from && $segment->getPosition() < $to) {
                $price += $segment->getPriceCents();
            }
        }

        return $price;
    }

    public function fullPrice(Trip $trip): int
    {
        return $this->priceFor($trip, 0, \count($trip->getStops()) - 1);
    }

    /**
     * Prix de chaque portion possible : [montée][descente] => centimes, avec montée < descente.
     *
     * @return array<int, array<int, int>>
     */
    public function priceGrid(Trip $trip): array
    {
        $grid = [];
        $last = \count($trip->getStops()) - 1;
        for ($from = 0; $from < $last; ++$from) {
            for ($to = $from + 1; $to <= $last; ++$to) {
                $grid[$from][$to] = $this->priceFor($trip, $from, $to);
            }
        }

        return $grid;
    }
}
