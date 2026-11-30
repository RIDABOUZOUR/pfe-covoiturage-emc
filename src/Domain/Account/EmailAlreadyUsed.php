<?php

namespace App\Domain\Account;

final class EmailAlreadyUsed extends \DomainException
{
    public function __construct(string $email, ?\Throwable $previous = null)
    {
        parent::__construct(\sprintf('Un compte existe déjà avec l\'email « %s ».', $email), 0, $previous);
    }
}
