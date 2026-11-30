<?php

namespace App\Domain\Account;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

/**
 * Crée un compte à partir de données déjà validées (US-01).
 */
final readonly class RegisterUser
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $users,
        private PasswordHasherFactoryInterface $hasherFactory,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws EmailAlreadyUsed si un compte utilise déjà cet email, quelle que soit la casse
     */
    public function __invoke(RegistrationData $data): User
    {
        $email = EmailAddress::normalize((string) $data->email);

        if (null !== $this->users->findOneByEmail($email)) {
            throw new EmailAlreadyUsed($email);
        }

        $user = new User(
            email: $email,
            hashedPassword: $this->hasherFactory->getPasswordHasher(User::class)->hash((string) $data->plainPassword),
            firstName: trim((string) $data->firstName),
            lastName: trim((string) $data->lastName),
            phone: MoroccanPhone::normalize((string) $data->phone),
            createdAt: $this->clock->now()->setTimezone(new \DateTimeZone('UTC')),
        );

        $this->entityManager->persist($user);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            // Deux inscriptions simultanées avec le même email : la contrainte unique tranche.
            throw new EmailAlreadyUsed($email, $e);
        }

        return $user;
    }
}
