<?php

namespace App\Domain\Trip;

use Symfony\Component\Validator\Constraint;

/**
 * Règles de recherche qui portent sur plusieurs champs (US-13) : deux villes différentes, un jour pas encore passé.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class ValidSearchCriteria extends Constraint
{
    public string $sameCity = 'Choisissez deux villes différentes.';
    public string $pastDate = 'Choisissez aujourd\'hui ou un jour à venir.';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
