<?php

namespace App\Domain\Account;

final class CannotRevokeOwnAdminRole extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Vous ne pouvez pas retirer votre propre rôle d\'administrateur : demandez-le à un autre administrateur.');
    }
}
