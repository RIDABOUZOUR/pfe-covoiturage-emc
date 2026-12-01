<?php

namespace App\Domain\Trip;

use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Le trajet ne respecte pas les règles de publication. Le formulaire les signale d'abord ;
 * cette exception garantit la règle même si l'on appelle le service sans passer par lui.
 */
final class InvalidTripPlan extends \DomainException
{
    public function __construct(public readonly ConstraintViolationListInterface $violations)
    {
        parent::__construct('Trajet invalide : '.(string) $violations);
    }
}
