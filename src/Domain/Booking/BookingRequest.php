<?php

namespace App\Domain\Booking;

use App\Domain\Payment\CardDetails;
use App\Entity\Trip;

/**
 * Demande de réservation : la portion (positions de montée et de descente), le nombre de places, la clé
 * d'idempotence générée à l'affichage du récapitulatif (US-19) et la carte qui paie (US-17).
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
        public CardDetails $card,
    ) {
    }
}
