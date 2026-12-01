<?php

namespace App\Twig;

use App\Domain\Booking\BookingStatus;
use App\Entity\Booking;
use Psr\Clock\ClockInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * {{ booking_state(booking) }} : où en est une réservation, du point de vue du passager (US-21).
 *
 * Le statut « effectuée » sera posé par la clôture automatique (US-23) ; en attendant, une réservation confirmée
 * dont la descente est passée s'affiche « Effectuée ». Le back-office garde les libellés neutres de BookingStatus.
 */
final readonly class BookingExtension
{
    public function __construct(private ClockInterface $clock)
    {
    }

    #[AsTwigFunction('booking_state')]
    public function state(Booking $booking): string
    {
        return match ($booking->getStatus()) {
            BookingStatus::CancelledByPassenger => 'Annulée par vous',
            BookingStatus::CancelledByDriver => 'Annulée par le conducteur',
            BookingStatus::Completed => 'Effectuée',
            BookingStatus::Confirmed => $booking->getToStop()->getArrivalAt() <= $this->clock->now() ? 'Effectuée' : 'Confirmée',
        };
    }
}
