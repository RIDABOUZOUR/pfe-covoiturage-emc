<?php

namespace App\Domain\Fleet;

final class PlateAlreadyRegistered extends \DomainException
{
    public function __construct(string $plate, ?\Throwable $previous = null)
    {
        parent::__construct(\sprintf('L\'immatriculation « %s » est déjà enregistrée.', $plate), 0, $previous);
    }
}
