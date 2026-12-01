<?php

namespace App\Domain\Payment;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Mouvement d'argent simulé lié à une réservation (US-17) : le débit à la réservation, le remboursement à
 * l'annulation. TranslatableInterface : EasyAdmin affiche le libellé français.
 */
enum PaymentType: string implements TranslatableInterface
{
    case Charge = 'charge';
    case Refund = 'refund';

    public function label(): string
    {
        return match ($this) {
            self::Charge => 'Débit',
            self::Refund => 'Remboursement',
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
