<?php

namespace App\Domain\Fleet;

final class InvalidPlate extends \DomainException
{
    public function __construct(string $input)
    {
        parent::__construct(\sprintf('« %s » n\'est pas une immatriculation valide.', $input));
    }
}
