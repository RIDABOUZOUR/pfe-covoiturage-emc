<?php

namespace App\Domain\Account;

final class InvalidPhoneNumber extends \DomainException
{
    public function __construct(string $input)
    {
        parent::__construct(\sprintf('« %s » n\'est pas un numéro de mobile marocain valide.', $input));
    }
}
