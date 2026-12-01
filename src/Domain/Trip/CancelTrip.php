<?php

namespace App\Domain\Trip;

use App\Domain\Trip\Event\TripCancelled;
use App\Entity\Trip;
use App\Entity\User;
use App\Repository\BookingRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Annule un trajet (US-12), seulement avant le départ. Le trajet disparaît aussitôt des recherches,
 * qui ne retiennent que les trajets publiés, et compte dans les annulations du conducteur.
 *
 * Dans la même transaction, chaque réservation confirmée passe à « annulée par le conducteur » et est
 * remboursée à 100 % (US-15). Les places ne sont pas rendues : plus personne ne peut réserver ce trajet.
 * Les emails partiront de TripCancelled.
 */
final readonly class CancelTrip
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ValidatorInterface $validator,
        private ClockInterface $clock,
        private EventDispatcherInterface $dispatcher,
        private WorkflowInterface $tripStateMachine,
        private WorkflowInterface $bookingStateMachine,
        private BookingRepository $bookings,
    ) {
    }

    /**
     * @throws TripNotCancellable        si le trajet est parti, annulé ou terminé, ou n'est pas celui du conducteur
     * @throws \InvalidArgumentException si le motif est trop long
     */
    public function __invoke(User $driver, Trip $trip, CancelTripData $data): void
    {
        if (\count($this->validator->validate($data)) > 0) {
            throw new \InvalidArgumentException(\sprintf('Le motif fait au plus %d caractères.', CancelTripData::MAX_REASON_LENGTH));
        }
        $reason = trim((string) $data->reason);

        $this->entityManager->wrapInTransaction(function () use ($driver, $trip, $reason): void {
            // Verrou puis relecture : une réservation concurrente attend la fin de l'annulation.
            $this->entityManager->lock($trip, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($trip);

            if ($trip->getDriver() !== $driver
                || !$trip->isEditableAt($this->clock->now())
                || !$this->tripStateMachine->can($trip, 'cancel')) {
                throw new TripNotCancellable();
            }

            $this->tripStateMachine->apply($trip, 'cancel');
            $trip->recordCancellation($this->clock->now(), '' === $reason ? null : $reason);
            foreach ($this->bookings->findConfirmedForTrip($trip) as $booking) {
                $this->bookingStateMachine->apply($booking, 'cancel_by_driver');
                $booking->recordCancellation($this->clock->now(), $booking->getTotalPriceCents());
            }
            $this->entityManager->flush();
        });

        $this->dispatcher->dispatch(new TripCancelled($trip));
    }
}
