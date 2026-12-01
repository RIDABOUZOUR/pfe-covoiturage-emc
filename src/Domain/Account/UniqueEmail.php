<?php

namespace App\Domain\Account;

use Symfony\Component\Validator\Constraint;

/**
 * Un email n'appartient qu'à un compte, à la casse et aux espaces près (US-01, corrections US-06).
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class UniqueEmail extends Constraint
{
    public string $message = 'Un compte existe déjà avec cet email.';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
