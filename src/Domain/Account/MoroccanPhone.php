<?php

namespace App\Domain\Account;

/**
 * Numéro de mobile marocain (06 ou 07), enregistré au format E.164 : +2126XXXXXXXX ou +2127XXXXXXXX.
 *
 * Formats acceptés à la saisie : 0612345678, +212612345678, 00212612345678, +212 0612345678,
 * avec espaces, points ou tirets entre les chiffres. Voir docs/DECISIONS.md.
 */
final class MoroccanPhone
{
    private const PATTERN = '/^(?:0|(?:\+|00)2120?)([67]\d{8})$/';

    public static function isValid(string $input): bool
    {
        return 1 === preg_match(self::PATTERN, self::strip($input));
    }

    /**
     * @throws InvalidPhoneNumber
     */
    public static function normalize(string $input): string
    {
        if (1 !== preg_match(self::PATTERN, self::strip($input), $matches)) {
            throw new InvalidPhoneNumber($input);
        }

        return '+212'.$matches[1];
    }

    private static function strip(string $input): string
    {
        return preg_replace('/[\s.\-]/', '', $input) ?? '';
    }
}
