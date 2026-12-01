<?php

namespace App\Domain\Notification;

/**
 * US-31 : ce que les gabarits d'email affichent d'une réservation. Préparé par PassengerEmails : aucun gabarit
 * ne reçoit d'entité.
 */
final readonly class BookingEmailView
{
    public function __construct(
        public string $passengerFirstName,
        public string $reference,
        public string $itinerary,
        public string $from,
        public \DateTimeImmutable $fromAt,
        public string $to,
        public \DateTimeImmutable $toAt,
        public int $seats,
        public int $totalCents,
        public string $url,
    ) {
    }
}
