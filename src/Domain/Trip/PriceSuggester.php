<?php

namespace App\Domain\Trip;

/**
 * US-28 : prix suggéré pour un tronçon = distance en km × 0,70 DH, arrondi aux 5 DH supérieurs.
 * Exemple : 173 km × 0,70 = 121,10 DH, donc 125 DH. Le conducteur reste libre de le modifier.
 *
 * Tout est calculé en entiers (centimes et mètres) : pas d'arrondi flottant sur l'argent.
 */
final class PriceSuggester
{
    /** 0,70 DH par km. */
    public const CENTS_PER_KM = 70;

    /** Arrondi aux 5 DH supérieurs. */
    public const ROUNDING_CENTS = 500;

    public function suggestCents(int $distanceM): int
    {
        if ($distanceM <= 0) {
            return self::ROUNDING_CENTS;
        }

        // centimes exacts = distanceM × 70 / 1000 ; arrondi au multiple de 500 supérieur, sans flottant.
        $step = 1000 * self::ROUNDING_CENTS;

        return intdiv($distanceM * self::CENTS_PER_KM + $step - 1, $step) * self::ROUNDING_CENTS;
    }
}
