<?php

namespace App\Domain\Trip;

use App\Domain\Trip\Event\TripCompleted;
use App\Entity\Trip;
use App\Repository\BookingRepository;
use App\Repository\TripRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Clôt les trajets terminés (US-23) : publiés, et dont la dernière étape est passée (arrivée <= maintenant).
 * Le trajet et ses réservations confirmées passent à « effectué(e) » ; les réservations annulées ne changent pas.
 *
 * Un trajet par transaction, sous verrou et après relecture : un second worker ou une relance ne clôt jamais
 * deux fois, et ne reprend jamais un trajet déjà clos. Appelé par le Scheduler et par app:trips:complete.
 */
final readonly class CompleteTrips
{
    public const BATCH_SIZE = 100;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TripRepository $trips,
        private BookingRepository $bookings,
        private ClockInterface $clock,
        private EventDispatcherInterface $dispatcher,
        private WorkflowInterface $tripStateMachine,
        private WorkflowInterface $bookingStateMachine,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return int le nombre de trajets clos
     */
    public function __invoke(): int
    {
        $now = $this->clock->now();
        $completed = 0;

        do {
            $ids = $this->trips->findIdsToComplete($now, self::BATCH_SIZE);
            $inBatch = 0;
            foreach ($ids as $id) {
                $trip = $this->complete($id, $now);
                if (null !== $trip) {
                    ++$inBatch;
                    $this->dispatcher->dispatch(new TripCompleted($trip));
                }
            }
            $completed += $inBatch;
            $this->entityManager->clear();
        } while (self::BATCH_SIZE === \count($ids) && $inBatch > 0);

        if ($completed > 0) {
            $this->logger->info('Clôture automatique : {count} trajet(s) clos.', ['count' => $completed]);
        }

        return $completed;
    }

    private function complete(int $id, \DateTimeImmutable $now): ?Trip
    {
        return $this->entityManager->wrapInTransaction(function () use ($id, $now): ?Trip {
            $trip = $this->entityManager->find(Trip::class, $id, LockMode::PESSIMISTIC_WRITE);
            if (null === $trip) {
                return null;
            }
            $this->entityManager->refresh($trip);
            if ($trip->getArrivalAt() > $now || !$this->tripStateMachine->can($trip, 'complete')) {
                return null;
            }

            $this->tripStateMachine->apply($trip, 'complete');
            foreach ($this->bookings->findConfirmedForTrip($trip) as $booking) {
                $this->bookingStateMachine->apply($booking, 'complete');
            }
            $this->entityManager->flush();

            return $trip;
        });
    }
}
