<?php

namespace App\Domain\Fleet;

use App\Entity\Vehicle;
use App\Repository\VehicleRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class UniquePlateValidator extends ConstraintValidator
{
    public function __construct(private readonly VehicleRepository $vehicles)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniquePlate) {
            throw new UnexpectedTypeException($constraint, UniquePlate::class);
        }
        if (!$value instanceof Vehicle) {
            throw new UnexpectedValueException($value, Vehicle::class);
        }
        if (!Plate::isValid($value->getPlate())) {
            return; // le format invalide est signalé par sa propre contrainte
        }

        $existing = $this->vehicles->findOneByPlate(Plate::normalize($value->getPlate()));

        if (null !== $existing && $existing->getId() !== $value->getId()) {
            $this->context->buildViolation($constraint->message)
                ->atPath('plate')
                ->addViolation();
        }
    }
}
