<?php

namespace App\Domain\Geography;

final class CityNameAlreadyUsed extends \DomainException
{
    public function __construct(string $name, ?\Throwable $previous = null)
    {
        parent::__construct(\sprintf('Une ville porte déjà le nom « %s ».', $name), 0, $previous);
    }
}
