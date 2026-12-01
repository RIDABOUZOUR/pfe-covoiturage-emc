<?php

namespace App\Domain\Booking;

/** US-16 / US-18 : toutes les places demandées sont accordées ensemble, ou aucune. */
final class NotEnoughSeats extends BookingRefused
{
    public function __construct(public readonly int $freeSeats)
    {
        parent::__construct(match ($freeSeats) {
            0 => 'Il n\'y a plus de place sur cette portion.',
            1 => 'Il ne reste qu\'une place sur cette portion.',
            default => \sprintf('Il ne reste que %d places sur cette portion.', $freeSeats),
        });
    }
}
