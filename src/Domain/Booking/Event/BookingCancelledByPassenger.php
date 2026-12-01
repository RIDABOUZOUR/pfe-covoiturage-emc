<?php

namespace App\Domain\Booking\Event;

use App\Entity\Booking;

/**
 * Le passager vient d'annuler sa réservation (US-22). Déclenché après l'enregistrement. L'email de
 * confirmation (US-31) y est abonné.
 */
final readonly class BookingCancelledByPassenger
{
    public function __construct(public Booking $booking)
    {
    }
}
