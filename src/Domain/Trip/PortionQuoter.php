<?php

namespace App\Domain\Trip;

use App\Entity\Trip;

/**
 * Devis d'une portion de trajet : prix (SegmentPricer) et places restantes, min(capacity - seats_booked)
 * sur les tronçons de la montée à la descente. Partagé par la recherche (US-13) et la fiche (US-14).
 */
final readonly class PortionQuoter
{
    public function __construct(private SegmentPricer $pricer)
    {
    }

    /**
     * @throws InvalidPortion si la montée n'est pas avant la descente ou sort du trajet
     */
    public function quote(Trip $trip, int $from, int $to, int $seats = 1): PortionQuote
    {
        $price = $this->pricer->priceFor($trip, $from, $to);
        $stops = $trip->getStops();
        $freeSeats = min(array_map(
            static fn ($segment): int => $segment->getFreeSeats(),
            \array_slice($trip->getSegments(), $from, $to - $from),
        ));

        return new PortionQuote($stops[$from], $stops[$to], $price, $price * $seats, $seats, $freeSeats);
    }
}
