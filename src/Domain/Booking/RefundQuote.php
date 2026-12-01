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
        public int $secondsLeft,
    ) {
    }

    /** Délai lisible avant la montée : « 3 jours », « 5 h », « moins d'une heure ». */
    public function delayLabel(): string
    {
        $hours = intdiv($this->secondsLeft, 3600);

        return match (true) {
            $hours >= 48 => \sprintf('%d jours', intdiv($hours, 24)),
            $hours >= 1 => \sprintf('%d h', $hours),
            default => 'moins d\'une heure',
        };
    }
}
