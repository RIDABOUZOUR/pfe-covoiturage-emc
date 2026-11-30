<?php

namespace App\Domain\Geography;

use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Nom d'une ville : forme affichée et slug, qui porte l'unicité (US-05).
 *
 * « Fès », « fes » et « FÈS » ont le même slug « fes » : ce sont la même ville.
 */
final class CityName
{
    /** Retire les espaces autour et réduit les espaces multiples, sans toucher à la casse ni aux accents. */
    public static function normalize(string $name): string
    {
        return preg_replace('/\s+/u', ' ', trim($name)) ?? trim($name);
    }

    public static function slug(string $name): string
    {
        return (new AsciiSlugger())->slug(self::normalize($name))->lower()->toString();
    }
}
