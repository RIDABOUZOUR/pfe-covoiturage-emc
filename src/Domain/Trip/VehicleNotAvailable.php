<?php

namespace App\Domain\Trip;

final class VehicleNotAvailable extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Choisissez l\'un de vos véhicules.');
    }
}
