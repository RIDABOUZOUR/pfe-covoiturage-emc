<?php

namespace App\Domain\Trip;

use App\Entity\Trip;
use App\Entity\TripStop;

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

    /**
     * US-14 : positions où l'on peut encore monter. Toutes les étapes sauf la dernière, dont l'horaire
     * n'est pas passé ; aucune si le trajet n'est pas publié.
     *
     * @return list<int>
     */
    public function boardingOptions(Trip $trip, \DateTimeImmutable $now): array
    {
        if (TripStatus::Published !== $trip->getStatus()) {
            return [];
        }

        $stops = \array_slice($trip->getStops(), 0, -1);
        $open = array_filter($stops, static fn (TripStop $stop): bool => $stop->getDepartureAt() > $now);

        return array_values(array_map(static fn (TripStop $stop): int => $stop->getPosition(), $open));
    }
}
