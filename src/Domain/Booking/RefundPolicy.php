<?php

namespace App\Domain\Booking;

use App\Entity\Booking;

/**
 * Barème d'annulation par le passager (US-22), mesuré jusqu'à l'heure de SA montée :
 * 24 h ou plus : 100 % ; de 2 h à moins de 24 h : 50 % ; moins de 2 h : rien ; montée passée : refusée.
 * Les seuils sont inclusifs (24 h tout juste : 100 %) ; le montant est arrondi au centime inférieur.
 */
final class RefundPolicy
{
    /** @var list<array{int, int}> délai minimal en secondes => taux en % */
    public const TIERS = [[24 * 3600, 100], [2 * 3600, 50], [0, 0]];

    /**
     * @throws CancellationRefused si la montée est passée
     */
    public function quote(Booking $booking, \DateTimeImmutable $now): RefundQuote
    {
        $boardingAt = $booking->getFromStop()->getDepartureAt();
        $delay = $boardingAt->getTimestamp() - $now->getTimestamp();
        if ($delay <= 0) {
            throw CancellationRefused::boardingPassed();
        }

        $rate = 0;
        foreach (self::TIERS as [$minDelay, $tierRate]) {
            if ($delay >= $minDelay) {
                $rate = $tierRate;
                break;
            }
        }
        $paid = $booking->getTotalPriceCents();

        return new RefundQuote($rate, intdiv($paid * $rate, 100), $paid, $boardingAt, $delay);
    }
}
