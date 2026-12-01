<?php

namespace App\Domain\Trip;

use App\Domain\Trip\Event\TripRescheduled;
use App\Entity\Trip;
use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Modifie un trajet (US-11).
 *
 * Sans réservation, tout est modifiable avec les règles de publication : l'itinéraire est reconstruit et
 * les horaires annoncés suivent. Dès la première réservation, seuls les horaires changent, chacun à
 * MAX_SHIFT_MINUTES au plus de son horaire annoncé ; TripRescheduled est alors déclenché.
 */
final readonly class EditTrip
{
    public const MAX_SHIFT_MINUTES = 30;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ValidatorInterface $validator,
        private ClockInterface $clock,
        private EventDispatcherInterface $dispatcher,
    ) {
    }

    /**
     * @return bool vrai si les horaires d'un trajet réservé ont été décalés (les passagers seront prévenus)
     *
     * @throws TripNotEditable     si le trajet est parti, annulé ou terminé, ou n'est pas celui du conducteur
     * @throws InvalidTripPlan     si une règle de publication ou la limite de 30 minutes n'est pas respectée
     * @throws VehicleNotAvailable si le véhicule n'appartient pas au conducteur ou est archivé
     * @throws TripBookedMeanwhile si le trajet est réservé et que la modification ne porte pas que sur les horaires
     */
    public function __invoke(User $driver, Trip $trip, TripData $data): bool
    {
        $previousTimes = $this->entityManager->wrapInTransaction(function () use ($driver, $trip, $data): ?array {
            // Verrou puis relecture : une réservation concurrente attend la fin de la modification.
            $this->entityManager->lock($trip, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($trip);
            foreach ($trip->getSegments() as $segment) {
                $this->entityManager->refresh($segment);
            }

            if ($trip->getDriver() !== $driver || !$trip->isEditableAt($this->clock->now())) {
                throw new TripNotEditable();
            }

            $violations = $this->validator->validate($data);
            if (\count($violations) > 0) {
                throw new InvalidTripPlan($violations);
            }

            if (!$trip->hasBookings()) {
                $this->rebuild($driver, $trip, $data);

                return null;
            }

            return $this->reschedule($trip, $data);
        });

        if (null === $previousTimes) {
            return false;
        }

        $this->dispatcher->dispatch(new TripRescheduled($trip, $previousTimes));

        return true;
    }

    private function rebuild(User $driver, Trip $trip, TripData $data): void
    {
        $vehicle = $data->vehicle;
        \assert(null !== $vehicle && null !== $data->seats);
        if ($vehicle->getOwner() !== $driver || $vehicle->isArchived()) {
            throw new VehicleNotAvailable();
        }

        // Deux flush : Doctrine insère avant de supprimer, ce qui heurterait les clés uniques
        // (trip_id, position) et (trip_id, city_id).
        $trip->replaceItinerary($vehicle, $data->seats);
        $this->entityManager->flush();

        foreach (array_values($data->stops) as $i => $stop) {
            \assert(null !== $stop->city && null !== $stop->at);
            $trip->addStop($stop->city, $stop->at, 0 === $i ? null : $stop->priceCents);
        }
        $this->entityManager->flush();
    }

    /**
     * @return array<int, \DateTimeImmutable>|null anciens horaires, ou null si rien n'a changé
     */
    private function reschedule(Trip $trip, TripData $data): ?array
    {
        $stops = $trip->getStops();
        $segments = $trip->getSegments();
        $wanted = array_values($data->stops);

        $sameStructure = $data->vehicle === $trip->getVehicle()
            && $data->seats === $trip->getTotalSeats()
            && \count($wanted) === \count($stops);
        foreach ($stops as $i => $stop) {
            $sameStructure = $sameStructure
                && $wanted[$i]->city === $stop->getCity()
                && (0 === $i || $wanted[$i]->priceCents === $segments[$i - 1]->getPriceCents());
        }
        if (!$sameStructure) {
            throw new TripBookedMeanwhile();
        }

        $times = [];
        $previousTimes = [];
        $violations = new ConstraintViolationList();
        foreach ($stops as $i => $stop) {
            $at = $wanted[$i]->at;
            \assert(null !== $at);
            $times[] = $at;
            $previousTimes[$i] = $stop->getDepartureAt();

            if (abs($at->getTimestamp() - $stop->getPlannedAt()->getTimestamp()) > self::MAX_SHIFT_MINUTES * 60) {
                $message = \sprintf(
                    '%s : on ne peut décaler l\'horaire que de %d minutes au plus par rapport à l\'horaire annoncé (%s). Pour un changement plus important, annulez le trajet.',
                    $stop->getCity()->getName(),
                    self::MAX_SHIFT_MINUTES,
                    $stop->getPlannedAt()->setTimezone(new \DateTimeZone('Africa/Casablanca'))->format('H:i'),
                );
                $violations->add(new ConstraintViolation($message, null, [], $data, "stops[$i].at", $at));
            }
        }
        if (\count($violations) > 0) {
            throw new InvalidTripPlan($violations);
        }

        $changed = array_any($stops, static fn ($stop, int $i): bool => $times[$i]->getTimestamp() !== $stop->getDepartureAt()->getTimestamp());
        if (!$changed) {
            return null;
        }

        $trip->reschedule($times);
        $this->entityManager->flush();

        return $previousTimes;
    }
}
