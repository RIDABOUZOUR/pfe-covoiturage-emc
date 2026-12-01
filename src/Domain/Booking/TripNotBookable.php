<?php

namespace App\Domain\Booking;

/** US-15 : un trajet annulé, terminé ou dont la montée est passée ne se réserve plus. */
final class TripNotBookable extends BookingRefused
{
    public static function cancelled(): self
    {
        return new self('Ce trajet a été annulé : il ne peut plus être réservé.');
    }

    public static function departed(): self
    {
        return new self('Ce trajet est déjà parti : il ne peut plus être réservé.');
    }

    public static function boardingPassed(): self
    {
        return new self('Le départ depuis cette étape est déjà passé : choisissez une autre montée.');
    }
}
