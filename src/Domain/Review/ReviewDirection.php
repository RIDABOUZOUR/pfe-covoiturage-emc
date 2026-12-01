<?php

namespace App\Domain\Review;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sens d'un avis : le passager note le conducteur (US-24), le conducteur note son passager (US-25).
 * TranslatableInterface : EasyAdmin affiche le libellé français.
 */
enum ReviewDirection: string implements TranslatableInterface
{
    case PassengerToDriver = 'passenger_to_driver';
    case DriverToPassenger = 'driver_to_passenger';

    public function label(): string
    {
        return match ($this) {
            self::PassengerToDriver => 'Passager → conducteur',
            self::DriverToPassenger => 'Conducteur → passager',
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
