<?php

namespace App\Domain\Account;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class UniqueEmailValidator extends ConstraintValidator
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniqueEmail) {
            throw new UnexpectedTypeException($constraint, UniqueEmail::class);
        }
        if (!$value instanceof User) {
            throw new UnexpectedValueException($value, User::class);
        }

        $email = EmailAddress::normalize($value->getEmail());
        if ('' === $email) {
            return;
        }

        $existing = $this->users->findOneByEmail($email);

        // Un compte qui garde son email (ou en change la casse) n'est pas son propre doublon.
        if (null !== $existing && $existing->getId() !== $value->getId()) {
            $this->context->buildViolation($constraint->message)
                ->atPath('email')
                ->addViolation();
        }
    }
}
