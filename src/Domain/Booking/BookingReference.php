<?php

namespace App\Domain\Booking;

/**
 * US-15 : référence unique d'une réservation, du type « CV-7K3M9P2Q ».
 *
 * 8 caractères tirés au hasard dans un alphabet sans 0/O ni 1/I, pour qu'elle se dicte au téléphone sans
 * ambiguïté : 32^8, soit plus de mille milliards de combinaisons. L'index unique de la base reste la garantie.
 */
final class BookingReference
{
    public const PATTERN = '/^CV-[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{8}$/';

    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public static function generate(): string
    {
        $reference = 'CV-';
        for ($i = 0; $i < 8; ++$i) {
            $reference .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
        }

        return $reference;
    }
}
