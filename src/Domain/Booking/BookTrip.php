<?php

namespace App\Domain\Booking;

use App\Domain\Booking\Event\BookingConfirmed;
use App\Domain\Trip\PortionQuoter;
use App\Domain\Trip\TripStatus;
use App\Entity\Booking;
use App\Entity\User;
use App\Repository\BookingRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Réserve une portion de trajet (US-15) : 1 à 4 places accordées ensemble ou pas du tout (US-16), jamais deux
 * fois la même place (US-18), une seule réservation pour un formulaire envoyé deux fois (US-19).
 *
 * Tout se passe dans une transaction, sous verrou PESSIMISTIC_WRITE du trajet : les réservations d'un même trajet passent l'une après
 * l'autre, et chacune relit les places libres après le verrou. Le CHECK chk_segment_seats est le dernier filet.
 * Une demande répétée avec la même clé attend le verrou, puis trouve la réservation déjà enregistrée.
 *
 * Paiement : la réservation est confirmée tout de suite ; US-17 ajoutera le paiement simulé dans cette transaction.
 */
final readonly class BookTrip
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BookingRepository $bookings,
        private PortionQuoter $quoter,
        private ClockInterface $clock,
        private EventDispatcherInterface $dispatcher,
    ) {
    }

    /**
     * @throws BookingRefused avec un message pour le passager
     */
    public function __invoke(User $passenger, BookingRequest $request): Booking
    {
        if ($request->seats < 1 || $request->seats > BookingRequest::MAX_SEATS) {
            throw InvalidBookingRequest::seats();
        }
        if (!Uuid::isValid($request->idempotencyKey)) {
            throw InvalidBookingRequest::keyAlreadyUsed();
        }

        $created = false;
        $booking = $this->inTransaction(function () use ($passenger, $request, &$created): Booking {
            $trip = $request->trip;
            $this->entityManager->lock($trip, LockMode::PESSIMISTIC_WRITE);

            // Relecture après le verrou : statut, horaires et places ont pu changer depuis l'affichage.
            $this->entityManager->refresh($trip);
            foreach ([...$trip->getStops(), ...$trip->getSegments()] as $part) {
                $this->entityManager->refresh($part);
            }

            $existing = $this->bookings->findOneByIdempotencyKey($request->idempotencyKey);
            if (null !== $existing) {
                if ($existing->getPassenger() !== $passenger || $existing->getTrip() !== $trip) {
                    throw InvalidBookingRequest::keyAlreadyUsed();
                }

                return $existing;
            }

            if ($trip->getDriver() === $passenger) {
                throw new CannotBookOwnTrip();
            }
            if (TripStatus::Cancelled === $trip->getStatus()) {
                throw TripNotBookable::cancelled();
            }
            if (TripStatus::Published !== $trip->getStatus()) {
                throw TripNotBookable::departed();
            }
            $last = \count($trip->getStops()) - 1;
            if ($request->from < 0 || $request->to > $last || $request->to <= $request->from) {
                throw InvalidBookingRequest::portion();
            }
            if (!\in_array($request->from, $this->quoter->boardingOptions($trip, $this->clock->now()), true)) {
                throw TripNotBookable::boardingPassed();
            }

            $quote = $this->quoter->quote($trip, $request->from, $request->to, $request->seats);
            if (!$quote->hasEnoughSeats()) {
                throw new NotEnoughSeats($quote->freeSeats);
            }

            foreach (\array_slice($trip->getSegments(), $request->from, $request->to - $request->from) as $segment) {
                $segment->reserve($request->seats);
            }
            $booking = new Booking(
                BookingReference::generate(),
                $trip,
                $passenger,
                $quote->boarding,
                $quote->alighting,
                $request->seats,
                $quote->totalCents,
                $request->idempotencyKey,
                $this->clock->now(),
            );
            $this->entityManager->persist($booking);
            $this->entityManager->flush();
            $created = true;

            return $booking;
        });

        if ($created) {
            $this->dispatcher->dispatch(new BookingConfirmed($booking));
        }

        return $booking;
    }

    /**
     * Comme wrapInTransaction, sauf pour un refus métier : il survient avant toute écriture, la transaction est
     * annulée mais l'EntityManager reste ouvert, pour réafficher le récapitulatif avec le message.
     *
     * @param callable(): Booking $operation
     */
    private function inTransaction(callable $operation): Booking
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $booking = $operation();
            $connection->commit();

            return $booking;
        } catch (\Throwable $e) {
            $connection->rollBack();
            if (!$e instanceof BookingRefused) {
                $this->entityManager->close();
            }

            throw $e;
        }
    }
}
