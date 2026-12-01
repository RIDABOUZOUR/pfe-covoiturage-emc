<?php

namespace App\Domain\Notification;

use App\Entity\Booking;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * US-31 : les emails envoyés au passager, un par événement qui touche sa réservation. Chaque email a une version
 * HTML et une version texte (templates/email/).
 */
final readonly class PassengerEmails
{
    public function __construct(
        private UrlGeneratorInterface $urls,
        #[Autowire(env: 'MAILER_FROM')]
        private string $from,
    ) {
    }

    public function bookingConfirmed(Booking $booking): TemplatedEmail
    {
        $vehicle = $booking->getTrip()->getVehicle();
        $driver = $booking->getTrip()->getDriver();

        return $this->email($booking, 'Réservation confirmée', 'booking_confirmed', [
            'driver' => $driver->getFirstName(),
            'driverPhone' => $driver->getPhone(),
            'vehicle' => \sprintf('%s %s, %s', $vehicle->getBrand(), $vehicle->getModel(), mb_strtolower($vehicle->getColor())),
            'plate' => $vehicle->getPlate(),
        ]);
    }

    /**
     * @param array<int, \DateTimeImmutable> $previousTimes anciens horaires, par position d'étape
     */
    public function tripRescheduled(Booking $booking, array $previousTimes): TemplatedEmail
    {
        return $this->email($booking, 'Horaires modifiés', 'trip_rescheduled', [
            'previousFromAt' => $previousTimes[$booking->getFromPosition()] ?? $booking->getFromStop()->getDepartureAt(),
            'previousToAt' => $previousTimes[$booking->getToPosition()] ?? $booking->getToStop()->getArrivalAt(),
        ]);
    }

    public function tripCancelled(Booking $booking): TemplatedEmail
    {
        return $this->email($booking, 'Trajet annulé', 'trip_cancelled', [
            'reason' => $booking->getTrip()->getCancellationReason(),
            'refundCents' => $booking->getRefundCents() ?? 0,
        ]);
    }

    public function bookingCancelled(Booking $booking): TemplatedEmail
    {
        return $this->email($booking, 'Annulation confirmée', 'booking_cancelled', [
            'refundCents' => $booking->getRefundCents() ?? 0,
        ]);
    }

    /**
     * Le changement d'horaire concerne-t-il la portion de ce passager ?
     *
     * @param array<int, \DateTimeImmutable> $previousTimes
     */
    public static function portionMoved(Booking $booking, array $previousTimes): bool
    {
        $from = $previousTimes[$booking->getFromPosition()] ?? null;
        $to = $previousTimes[$booking->getToPosition()] ?? null;

        return (null !== $from && $from != $booking->getFromStop()->getDepartureAt())
            || (null !== $to && $to != $booking->getToStop()->getArrivalAt());
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function email(Booking $booking, string $subject, string $template, array $extra): TemplatedEmail
    {
        $passenger = $booking->getPassenger();
        $view = new BookingEmailView(
            passengerFirstName: $passenger->getFirstName(),
            reference: $booking->getReference(),
            itinerary: $booking->getPortion(),
            from: $booking->getFromStop()->getCity()->getName(),
            fromAt: $booking->getFromStop()->getDepartureAt(),
            to: $booking->getToStop()->getCity()->getName(),
            toAt: $booking->getToStop()->getArrivalAt(),
            seats: $booking->getSeats(),
            totalCents: $booking->getTotalPriceCents(),
            url: $this->urls->generate('app_booking_show', ['reference' => $booking->getReference()], UrlGeneratorInterface::ABSOLUTE_URL),
        );
        $date = \IntlDateFormatter::create('fr_FR', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'Africa/Casablanca', null, 'EEEE d MMMM')
            ->format($view->fromAt);

        return new TemplatedEmail()
            ->from(Address::create($this->from))
            ->to(new Address($passenger->getEmail(), $passenger->getFullName()))
            ->subject(\sprintf('%s : %s, %s', $subject, $view->itinerary, $date))
            ->htmlTemplate("email/$template.html.twig")
            ->textTemplate("email/$template.txt.twig")
            ->context(['booking' => $view, 'subject' => $subject] + $extra);
    }
}
