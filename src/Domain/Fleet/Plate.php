<?php

namespace App\Domain\Fleet;

/**
 * Immatriculation d'un véhicule, normalisée pour garantir son unicité (US-07).
 *
 * Saisie : chiffres et lettres latines ou arabes, groupes séparés par des espaces, tirets ou « | ».
 * Forme enregistrée : majuscules, groupes séparés par un seul tiret, 4 à 20 caractères, au moins un chiffre.
 * Exemples : « 12345 a 6 » → « 12345-A-6 », « 12345|أ|6 » → « 12345-أ-6 ». Voir docs/DECISIONS.md.
 */
final class Plate
{
    private const NORMALIZED = '/^[0-9A-Z\p{Arabic}]+(?:-[0-9A-Z\p{Arabic}]+)*$/u';

    public static function isValid(string $input): bool
    {
        $plate = self::format($input);

        return 1 === preg_match(self::NORMALIZED, $plate)
            && 1 === preg_match('/\d/', $plate)
            && mb_strlen($plate) >= 4
            && mb_strlen($plate) <= 20;
    }

    /**
     * @throws InvalidPlate
     */
    public static function normalize(string $input): string
    {
        if (!self::isValid($input)) {
            throw new InvalidPlate($input);
        }

        return self::format($input);
    }

    private static function format(string $input): string
    {
        $groups = preg_split('/[\s\-|]+/u', mb_strtoupper(trim($input)), -1, \PREG_SPLIT_NO_EMPTY) ?: [];

        return implode('-', $groups);
    }
}
