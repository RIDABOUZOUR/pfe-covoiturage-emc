<?php

namespace App\Domain\Payment;

use App\Domain\Booking\BookingRefused;

/** US-17 : la banque (simulée) refuse le paiement. Aucune réservation n'est créée, aucune place consommée. */
final class PaymentDeclined extends BookingRefused
{
    public function __construct()
    {
        parent::__construct('Paiement refusé par votre banque : aucune somme n\'a été débitée et aucune place n\'est réservée.');
    }
}
