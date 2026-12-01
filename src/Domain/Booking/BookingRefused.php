<?php

namespace App\Domain\Booking;

/**
 * Réservation refusée pour une raison métier. Le message s'adresse au passager et s'affiche tel quel.
 */
abstract class BookingRefused extends \DomainException
{
}
