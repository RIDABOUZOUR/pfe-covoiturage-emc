<?php

namespace App\Domain\Trip;

/** US-11 : un trajet parti, annulé ou terminé ne se modifie plus. */
final class TripNotEditable extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Ce trajet est déjà parti ou annulé : il ne peut plus être modifié.');
    }
}
