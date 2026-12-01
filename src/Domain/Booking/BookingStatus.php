<?php

namespace App\Domain\Booking;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Cycle de vie d'une réservation, piloté par le workflow « booking » (docs/diagrams/06-etats-reservation.drawio).
 * TranslatableInterface : EasyAdmin affiche le libellé français.
 */
enum BookingStatus: string implements TranslatableInterface
{
    case Confirmed = 'confirmed';
    case CancelledByPassenger = 'cancelled_by_passenger';
    case CancelledByDriver = 'cancelled_by_driver';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Confirmed => 'Confirmée',
            self::CancelledByPassenger => 'Annulée par le passager',
            self::CancelledByDriver => 'Annulée par le conducteur',
            self::Completed => 'Effectuée',
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
