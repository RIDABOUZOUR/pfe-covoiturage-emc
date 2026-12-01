<?php

namespace App\Domain\Trip;

/** US-12 : l'annulation n'est possible qu'avant le départ, sur un trajet publié, par son conducteur. */
final class TripNotCancellable extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Ce trajet est déjà parti ou annulé : il ne peut plus être annulé.');
    }
}
