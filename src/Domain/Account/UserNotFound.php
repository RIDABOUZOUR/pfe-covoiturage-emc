<?php

namespace App\Domain\Account;

final class UserNotFound extends \DomainException
{
    public function __construct(string $email)
    {
        parent::__construct(\sprintf('Aucun compte avec l\'email « %s ».', $email));
    }
}
