<?php

namespace App\Domain\Geography;

final class CityInUse extends \DomainException
{
    public function __construct(string $name, ?\Throwable $previous = null)
    {
        parent::__construct(\sprintf('La ville « %s » est utilisée par un trajet : elle ne peut pas être supprimée.', $name), 0, $previous);
    }
}
