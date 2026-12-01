<?php

namespace App\Domain\Fleet;

final class VehicleInUse extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Ce véhicule est prévu pour un trajet à venir : il ne peut pas être supprimé.');
    }
}
