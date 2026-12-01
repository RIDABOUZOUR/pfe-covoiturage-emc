<?php

namespace App\Domain\Payment;

use App\Domain\Booking\BookingRefused;

/** US-17 : la carte saisie n'est pas utilisable ; rien n'est tenté auprès de la banque. */
final class InvalidCard extends BookingRefused
{
    public static function number(): self
    {
        return new self('Numéro de carte invalide : vérifiez les chiffres saisis.');
    }

    public static function expiry(): self
    {
        return new self('Date d\'expiration invalide : saisissez-la au format MM/AA.');
    }

    public static function expired(): self
    {
        return new self('Cette carte a expiré.');
    }

    public static function cvc(): self
    {
        return new self('Le cryptogramme (CVC) compte 3 chiffres, au dos de la carte.');
    }
}
