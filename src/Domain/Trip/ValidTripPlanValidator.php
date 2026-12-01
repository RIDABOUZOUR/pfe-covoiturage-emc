<?php

namespace App\Domain\Trip;

use App\Domain\Money\Dh;
use Psr\Clock\ClockInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class ValidTripPlanValidator extends ConstraintValidator
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidTripPlan) {
            throw new UnexpectedTypeException($constraint, ValidTripPlan::class);
        }
        if (!$value instanceof TripData) {
            throw new UnexpectedValueException($value, TripData::class);
        }

        $this->validateStops($value, $constraint);

        if (null !== $value->vehicle && null !== $value->seats && $value->seats > $value->vehicle->getSeats()) {
            $this->context->buildViolation($constraint->tooManySeats)
                ->setParameter('{{ seats }}', (string) $value->vehicle->getSeats())
                ->atPath('seats')
                ->addViolation();
        }
    }

    private function validateStops(TripData $trip, ValidTripPlan $constraint): void
    {
        $seenCities = [];
        $previousAt = null;

        foreach (array_values($trip->stops) as $i => $stop) {
            if (0 === $i && null !== $stop->at && $stop->at <= $this->clock->now()) {
                $this->violation($constraint->departureInFuture, "stops[$i].at");
            }
            if (null !== $previousAt && null !== $stop->at && $stop->at <= $previousAt) {
                $this->violation($constraint->timesInOrder, "stops[$i].at");
            }
            $previousAt = $stop->at ?? $previousAt;

            if (null !== $stop->city) {
                $key = $stop->city->getId() ?? spl_object_id($stop->city);
                if (isset($seenCities[$key])) {
                    $this->violation($constraint->cityOnce, "stops[$i].city");
                }
                $seenCities[$key] = true;
            }

            if ($i > 0) {
                if (null === $stop->priceCents) {
                    $this->violation($constraint->priceMissing, "stops[$i].priceCents");
                } elseif ($stop->priceCents <= 0) {
                    $this->violation($constraint->pricePositive, "stops[$i].priceCents");
                } elseif ($stop->priceCents > TripData::MAX_SEGMENT_PRICE_CENTS) {
                    $this->context->buildViolation($constraint->priceTooHigh)
                        ->setParameter('{{ max }}', Dh::format(TripData::MAX_SEGMENT_PRICE_CENTS))
                        ->atPath("stops[$i].priceCents")
                        ->addViolation();
                }
            }
        }
    }

    private function violation(string $message, string $path): void
    {
        $this->context->buildViolation($message)->atPath($path)->addViolation();
    }
}
