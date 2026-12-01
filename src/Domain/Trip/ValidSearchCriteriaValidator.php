<?php

namespace App\Domain\Trip;

use Psr\Clock\ClockInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class ValidSearchCriteriaValidator extends ConstraintValidator
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidSearchCriteria) {
            throw new UnexpectedTypeException($constraint, ValidSearchCriteria::class);
        }
        if (!$value instanceof SearchCriteria) {
            throw new UnexpectedValueException($value, SearchCriteria::class);
        }

        if (null !== $value->from && $value->from === $value->to) {
            $this->context->buildViolation($constraint->sameCity)->atPath('to')->addViolation();
        }

        $today = $this->clock->now()->setTimezone(new \DateTimeZone(SearchCriteria::TIMEZONE))->format('Y-m-d');
        if (null !== $value->date && $value->date->format('Y-m-d') < $today) {
            $this->context->buildViolation($constraint->pastDate)->atPath('date')->addViolation();
        }
    }
}
