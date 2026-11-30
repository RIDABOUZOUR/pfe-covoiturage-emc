<?php

namespace App\Domain\Account;

/**
 * Forme canonique d'un email : sans espaces autour, en minuscules (voir docs/DECISIONS.md).
 * Utilisée à l'inscription (US-01) et à la connexion (US-02) pour que la casse ne compte jamais.
 */
final class EmailAddress
{
    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
