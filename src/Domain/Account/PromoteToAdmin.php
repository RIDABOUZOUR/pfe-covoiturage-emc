<?php

namespace App\Domain\Account;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Donne le rôle administrateur à un compte existant (accès au back-office, US-04).
 */
final readonly class PromoteToAdmin
{
    public const ROLE = 'ROLE_ADMIN';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $users,
    ) {
    }

    /**
     * @throws UserNotFound
     */
    public function __invoke(string $email): User
    {
        $email = EmailAddress::normalize($email);
        $user = $this->users->findOneByEmail($email) ?? throw new UserNotFound($email);

        if (!\in_array(self::ROLE, $user->getRoles(), true)) {
            $user->setRoles([...array_values(array_diff($user->getRoles(), ['ROLE_USER'])), self::ROLE]);
            $this->entityManager->flush();
        }

        return $user;
    }
}
