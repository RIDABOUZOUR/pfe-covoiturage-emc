<?php

namespace App\Domain\Fleet;

final class SeatsBelowUpcomingOffer extends \DomainException
{
    public function __construct(public readonly int $offeredSeats)
    {
        parent::__construct(\sprintf(
            'Un trajet à venir propose %d places avec ce véhicule : il doit garder au moins %d places passagers.',
            $offeredSeats,
            $offeredSeats,
        ));
    }
}
