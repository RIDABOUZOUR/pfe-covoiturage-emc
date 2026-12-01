<?php

namespace App\Domain\Booking;

use App\Domain\Booking\Event\BookingCancelledByPassenger;
use App\Domain\Payment\PaymentGateway;
use App\Entity\Booking;
use App\Entity\Payment;
use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Le passager annule sa réservation (US-22), selon RefundPolicy, au montant qu'il a vu avant de confirmer.
 *
 * Sous le même verrou que BookTrip (le trajet) : la réservation et les tronçons sont relus, les places rendues
 * (US-20) et le remboursement fait par la banque simulée, dans la même transaction. Si le montant a changé
 * depuis l'affichage (un seuil franchi entre-temps), rien n'est annulé.
 */
final readonly class CancelBooking
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private RefundPolicy $policy,
        private ClockInterface $clock,
        private EventDispatcherInterface $dispatcher,
        private WorkflowInterface $bookingStateMachine,
        private PaymentGateway $gateway,
    ) {
    }

    /**
     * @param int $shownRefundCents le montant affiché au passager sur la page de confirmation
     *
     * @throws CancellationRefused avec un message pour le passager
     */
    public function __invoke(User $passenger, Booking $booking, int $shownRefundCents): RefundQuote
    {
        $quote = $this->inTransaction(function () use ($passenger, $booking, $shownRefundCents): RefundQuote {
            $trip = $booking->getTrip();
            $this->entityManager->lock($trip, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($trip);
            $this->entityManager->refresh($booking);
            foreach ($trip->getSegments() as $segment) {
                $this->entityManager->refresh($segment);
            }

            if ($booking->getPassenger() !== $passenger) {
                throw CancellationRefused::notYours();
            }
            if (!$this->bookingStateMachine->can($booking, 'cancel_by_passenger')) {
                throw CancellationRefused::notCancellable();
            }
            $now = $this->clock->now();
            $quote = $this->policy->quote($booking, $now);
            if ($quote->amountCents !== $shownRefundCents) {
                throw CancellationRefused::refundChanged();
            }

            $this->bookingStateMachine->apply($booking, 'cancel_by_passenger');
            $booking->recordCancellation($now, $quote->amountCents);
            $length = $booking->getToPosition() - $booking->getFromPosition();
            foreach (\array_slice($trip->getSegments(), $booking->getFromPosition(), $length) as $segment) {
                $segment->release($booking->getSeats());
            }
            $charge = $booking->getCharge();
            if ($quote->amountCents > 0 && null !== $charge) {
                Payment::refund($charge, $quote->amountCents, $this->gateway->refund($charge, $quote->amountCents), $now);
            }
            $this->entityManager->flush();

            return $quote;
        });

        $this->dispatcher->dispatch(new BookingCancelledByPassenger($booking));

        return $quote;
    }

    /**
     * Comme wrapInTransaction, sauf pour un refus : il survient avant toute écriture, la transaction est annulée
     * mais l'EntityManager reste ouvert, pour réafficher la page avec le message.
     *
     * @param callable(): RefundQuote $operation
     */
    private function inTransaction(callable $operation): RefundQuote
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $quote = $operation();
            $connection->commit();

            return $quote;
        } catch (\Throwable $e) {
            $connection->rollBack();
            if (!$e instanceof CancellationRefused) {
                $this->entityManager->close();
            }

            throw $e;
        }
    }
}
