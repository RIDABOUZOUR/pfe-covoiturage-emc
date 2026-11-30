<?php

namespace App\Domain\Geography;

use App\Entity\City;
use App\Repository\CityRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class UniqueCityNameValidator extends ConstraintValidator
{
    public function __construct(private readonly CityRepository $cities)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniqueCityName) {
            throw new UnexpectedTypeException($constraint, UniqueCityName::class);
        }
        if (!$value instanceof City) {
            throw new UnexpectedValueException($value, City::class);
        }
        if ('' === CityName::normalize($value->getName())) {
            return;
        }

        $existing = $this->cities->findOneBySlug(CityName::slug($value->getName()));

        // En modification, la ville peut garder son nom (ou en changer la casse) sans être son propre doublon.
        if (null !== $existing && $existing->getId() !== $value->getId()) {
            $this->context->buildViolation($constraint->message)
                ->atPath('name')
                ->addViolation();
        }
    }
}
