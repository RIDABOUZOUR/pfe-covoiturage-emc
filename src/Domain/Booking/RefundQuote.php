<?php

namespace App\Domain\Booking;

/**
 * US-22 : ce que rapporterait l'annulation maintenant. Taux en %, montant en centimes de dirham.
 */
final readonly class RefundQuote
{
    public function __construct(
        public int $rate,
        public int $amountCents,
        public int $paidCents,
        public \DateTimeImmutable $boardingAt,
    ) {
    }
}
