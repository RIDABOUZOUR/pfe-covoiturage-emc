<?php

namespace App\Domain\Booking\Event;

use App\Entity\Booking;

/**
 * Une réservation vient d'être confirmée (US-15). Déclenché après l'enregistrement, une seule fois même si le
 * formulaire est renvoyé. L'email de confirmation
 * (US-31) y est abonné.
 */
final readonly class BookingConfirmed
{
    public function __construct(public Booking $booking)
    {
    }
}
