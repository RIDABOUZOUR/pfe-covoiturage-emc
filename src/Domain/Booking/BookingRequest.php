<?php

namespace App\Domain\Booking;

use App\Entity\Trip;

/**
 * Demande de réservation : la portion (positions de montée et de descente), le nombre de places et la clé
 * d'idempotence générée à l'affichage du récapitulatif (US-19).
 */
final readonly class BookingRequest
{
    /** US-16 : de 1 à 4 places par réservation. */
    public const MAX_SEATS = 4;

    public function __construct(
        public Trip $trip,
        public int $from,
        public int $to,
        public int $seats,
        public string $idempotencyKey,
    ) {
    }
}
