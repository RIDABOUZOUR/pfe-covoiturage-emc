<?php

namespace App\Domain\Money;

/**
 * Affichage des montants en dirhams, comme le demande PLAN.md : « 1 250,50 DH ».
 *
 * Les montants circulent toujours en centimes (int) ; ce format ne sert qu'à l'affichage.
 * Espace fine insécable pour les milliers, espace insécable avant « DH » : le montant ne se coupe jamais.
 */
final class Dh
{
    private const THOUSANDS_SEPARATOR = "\u{202F}";
    private const UNIT_SEPARATOR = "\u{00A0}";

    public static function format(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';

        return $sign.number_format(abs($cents) / 100, 2, ',', self::THOUSANDS_SEPARATOR).self::UNIT_SEPARATOR.'DH';
    }
}
