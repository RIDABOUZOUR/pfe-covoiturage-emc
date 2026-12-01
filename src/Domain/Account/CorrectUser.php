<?php

namespace App\Domain\Account;

use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Enregistre les corrections d'un compte faites par un administrateur, déjà validées (US-06).
 */
final readonly class CorrectUser
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @throws CannotRevokeOwnAdminRole si l'administrateur se retire son propre rôle (les changements sont alors annulés)
     * @throws EmailAlreadyUsed         si un autre compte a pris cet email entre-temps
     */
    public function __invoke(User $user, User $admin): void
    {
        if (null !== $user->getId() && $user->getId() === $admin->getId() && !$user->isAdmin()) {
            // Sinon le dernier administrateur pourrait s'enfermer dehors.
            $this->entityManager->refresh($user);

            throw new CannotRevokeOwnAdminRole();
        }

        $user->setEmail(EmailAddress::normalize($user->getEmail()));
        $user->setPhone(MoroccanPhone::normalize($user->getPhone()));
        $user->setFirstName(trim($user->getFirstName()));
        $user->setLastName(trim($user->getLastName()));

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw new EmailAlreadyUsed($user->getEmail(), $e);
        }
    }
}
