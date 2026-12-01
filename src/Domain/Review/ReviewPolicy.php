<?php

namespace App\Domain\Review;

use App\Domain\Booking\BookingStatus;
use App\Entity\Booking;
use App\Entity\User;

/**
 * Qui peut noter qui, et quand (US-24, US-25) :
 * - le passager d'une réservation note le conducteur du trajet ; le conducteur note ce passager. Personne d'autre :
 *   un passager ne note jamais un autre passager, un conducteur seulement les passagers de ses trajets ;
 * - la réservation est effectuée (statut posé par la clôture d'US-23) ;
 * - dans les 14 jours suivant l'arrivée du trajet, 14 × 24 h tout juste compris.
 * L'unicité (un avis par réservation et par sens) est vérifiée par SubmitReview et par la base.
 */
final class ReviewPolicy
{
    public const WINDOW_DAYS = 14;

    /**
     * @throws ReviewRefused
     */
    public function check(User $author, Booking $booking, ReviewDirection $direction, \DateTimeImmutable $now): void
    {
        $expectedAuthor = ReviewDirection::PassengerToDriver === $direction ? $booking->getPassenger() : $booking->getTrip()->getDriver();
        if (null === $author->getId() || $expectedAuthor->getId() !== $author->getId()) {
            throw ReviewRefused::notYours();
        }
        if (BookingStatus::Completed !== $booking->getStatus()) {
            throw ReviewRefused::notCompleted();
        }
        if ($now > $this->deadline($booking)) {
            throw ReviewRefused::tooLate();
        }
    }

    public function allows(User $author, Booking $booking, ReviewDirection $direction, \DateTimeImmutable $now): bool
    {
        try {
            $this->check($author, $booking, $direction, $now);

            return true;
        } catch (ReviewRefused) {
            return false;
        }
    }

    public function deadline(Booking $booking): \DateTimeImmutable
    {
        return $booking->getTrip()->getArrivalAt()->modify(\sprintf('+%d days', self::WINDOW_DAYS));
    }
}
