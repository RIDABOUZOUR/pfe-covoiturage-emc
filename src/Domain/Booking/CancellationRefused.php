<?php

namespace App\Domain\Booking;

/**
 * US-22 : annulation refusée pour une raison métier. Le message s'adresse au passager et s'affiche tel quel.
 */
final class CancellationRefused extends \DomainException
{
    public static function boardingPassed(): self
    {
        return new self('Votre montée est déjà passée : la réservation ne peut plus être annulée.');
    }

    public static function notCancellable(): self
    {
        return new self('Cette réservation est déjà annulée ou terminée.');
    }

    public static function notYours(): self
    {
        return new self('Cette réservation n\'est pas la vôtre.');
    }

    public static function refundChanged(): self
    {
        return new self('Le montant remboursé a changé depuis l\'affichage de la page : vérifiez le nouveau montant puis confirmez.');
    }
}
