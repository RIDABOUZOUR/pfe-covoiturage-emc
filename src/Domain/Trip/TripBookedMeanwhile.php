<?php

namespace App\Domain\Trip;

/**
 * US-11 : le trajet a des réservations, mais la modification touche autre chose que les horaires.
 * Arrive quand une réservation tombe entre l'affichage du formulaire et son envoi.
 */
final class TripBookedMeanwhile extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Une réservation vient d\'arriver : seuls les horaires peuvent encore changer.');
    }
}
