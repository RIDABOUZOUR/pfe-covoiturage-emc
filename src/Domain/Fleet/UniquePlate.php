<?php

namespace App\Domain\Fleet;

use Symfony\Component\Validator\Constraint;

/**
 * Une immatriculation n'est enregistrée qu'une fois, quelle que soit sa graphie (US-07, corrections US-06).
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class UniquePlate extends Constraint
{
    public string $message = 'Cette immatriculation est déjà enregistrée.';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
