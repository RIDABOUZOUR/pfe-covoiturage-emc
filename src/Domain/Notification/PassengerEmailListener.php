<?php

namespace App\Domain\Notification;

use App\Domain\Booking\Event\BookingCancelledByPassenger;
use App\Domain\Booking\Event\BookingConfirmed;
use App\Domain\Trip\Event\TripCancelled;
use App\Domain\Trip\Event\TripRescheduled;
use App\Entity\Booking;
use App\Repository\BookingRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\MailerInterface;

/**
 * US-31 : prévient les passagers par email. Les événements sont déclenchés après l'enregistrement ; l'email est
 * rendu ici puis mis en file Messenger (transport async), et le worker l'envoie.
 *
 * Une erreur (gabarit, file) est journalisée et ne remonte jamais : la réservation ou l'annulation reste valide.
 */
final readonly class PassengerEmailListener
{
    public function __construct(
        private PassengerEmails $emails,
        private MailerInterface $mailer,
        private BookingRepository $bookings,
        private LoggerInterface $logger,
    ) {
    }

    #[AsEventListener]
    public function onBookingConfirmed(BookingConfirmed $event): void
    {
        $this->send($event->booking, fn (Booking $b): TemplatedEmail => $this->emails->bookingConfirmed($b));
    }

    #[AsEventListener]
    public function onTripRescheduled(TripRescheduled $event): void
    {
        foreach ($this->bookings->findConfirmedForTrip($event->trip) as $booking) {
            if (PassengerEmails::portionMoved($booking, $event->previousTimes)) {
                $this->send($booking, fn (Booking $b): TemplatedEmail => $this->emails->tripRescheduled($b, $event->previousTimes));
            }
        }
    }

    #[AsEventListener]
    public function onTripCancelled(TripCancelled $event): void
    {
        foreach ($this->bookings->findCancelledByDriverForTrip($event->trip) as $booking) {
            $this->send($booking, fn (Booking $b): TemplatedEmail => $this->emails->tripCancelled($b));
        }
    }

    #[AsEventListener]
    public function onBookingCancelledByPassenger(BookingCancelledByPassenger $event): void
    {
        $this->send($event->booking, fn (Booking $b): TemplatedEmail => $this->emails->bookingCancelled($b));
    }

    /**
     * @param \Closure(Booking): TemplatedEmail $build
     */
    private function send(Booking $booking, \Closure $build): void
    {
        try {
            $this->mailer->send($build($booking));
        } catch (\Throwable $e) {
            $this->logger->error('Email au passager non envoyé pour la réservation {reference} : {error}', [
                'reference' => $booking->getReference(),
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }
}
