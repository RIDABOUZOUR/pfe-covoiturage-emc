<?php

namespace App\Domain\Geography;

use Symfony\Component\Validator\Constraint;

/**
 * Deux villes ne peuvent pas avoir le même nom, à la casse et aux accents près (US-05).
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class UniqueCityName extends Constraint
{
    public string $message = 'Une ville porte déjà ce nom.';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
