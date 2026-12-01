<?php

namespace App\Domain\Booking;

/** Portion ou nombre de places impossibles (US-15, US-16). */
final class InvalidBookingRequest extends BookingRefused
{
    public static function portion(): self
    {
        return new self('Choisissez une descente après la montée.');
    }

    public static function seats(): self
    {
        return new self(\sprintf('Vous pouvez réserver de 1 à %d places.', BookingRequest::MAX_SEATS));
    }

    public static function keyAlreadyUsed(): self
    {
        return new self('Ce formulaire de réservation a déjà servi. Rechargez la page pour réserver à nouveau.');
    }
}
