<?php

namespace App\Domain\Invoicing;

use App\Domain\Booking\Event\BookingCancelledByPassenger;
use App\Domain\Booking\Event\BookingConfirmed;
use App\Domain\Trip\Event\TripCancelled;
use App\Entity\Payment;
use App\Repository\BookingRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * US-32 : émet la facture après le débit et l'avoir après le remboursement. Les événements sont déclenchés
 * après l'enregistrement. Priorité 10 : la pièce existe avant que l'email d'US-31 (priorité 0) la joigne.
 *
 * Une erreur est journalisée et ne remonte jamais ; `app:invoices:issue` rattrape les pièces manquantes.
 */
final readonly class InvoiceListener
{
    public const PRIORITY = 10;

    public function __construct(
        private IssueInvoice $issue,
        private BookingRepository $bookings,
        private LoggerInterface $logger,
    ) {
    }

    #[AsEventListener(priority: self::PRIORITY)]
    public function onBookingConfirmed(BookingConfirmed $event): void
    {
        $this->issueFor($event->booking->getCharge());
    }

    #[AsEventListener(priority: self::PRIORITY)]
    public function onBookingCancelledByPassenger(BookingCancelledByPassenger $event): void
    {
        $this->issueFor($event->booking->getRefund());
    }

    #[AsEventListener(priority: self::PRIORITY)]
    public function onTripCancelled(TripCancelled $event): void
    {
        foreach ($this->bookings->findCancelledByDriverForTrip($event->trip) as $booking) {
            $this->issueFor($booking->getRefund());
        }
    }

    private function issueFor(?Payment $payment): void
    {
        if (null === $payment) {
            return; // pas de débit (réservation antérieure à US-17) ou remboursement nul
        }

        try {
            ($this->issue)($payment);
        } catch (\Throwable $e) {
            $this->logger->error('Facture non émise pour la réservation {reference} : {error}', [
                'reference' => $payment->getBooking()->getReference(),
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }
}
