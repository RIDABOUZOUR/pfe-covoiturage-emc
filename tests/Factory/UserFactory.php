<?php

namespace App\Tests\Factory;

use App\Entity\User;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    /** Mot de passe en clair correspondant au hash par défaut. */
    public const PASSWORD = 'motdepasse';

    /** Hash bcrypt (coût 4) de PASSWORD, calculé une fois pour garder les tests rapides. */
    private const PASSWORD_HASH = '$2y$04$mXzQZnobNRAbTOLjV8ZVieJ.5fbUYJ3pi66Ih6pLPXPDmk019KrNG';

    public static function class(): string
    {
        return User::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'email' => self::faker()->unique()->safeEmail(),
            'hashedPassword' => self::PASSWORD_HASH,
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
            'phone' => '+2126'.self::faker()->numerify('########'),
            'createdAt' => new \DateTimeImmutable('2026-11-01 09:00:00', new \DateTimeZone('UTC')),
        ];
    }
}
