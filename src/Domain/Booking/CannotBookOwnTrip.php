<?php

namespace App\Domain\Booking;

/** US-15 : on ne réserve pas son propre trajet. */
final class CannotBookOwnTrip extends BookingRefused
{
    public function __construct()
    {
        parent::__construct('Vous ne pouvez pas réserver votre propre trajet.');
    }
}
