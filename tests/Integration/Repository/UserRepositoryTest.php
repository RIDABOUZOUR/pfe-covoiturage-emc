<?php

namespace App\Tests\Integration\Repository;

use App\Repository\UserRepository;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class UserRepositoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    /**
     * US-02 : l'email saisi à la connexion est normalisé comme à l'inscription.
     */
    public function testLoadUserByIdentifierIgnoreLaCasseEtLesEspaces(): void
    {
        UserFactory::createOne(['email' => 'amina@example.ma']);

        $user = self::getContainer()->get(UserRepository::class)->loadUserByIdentifier('  Amina@Example.MA ');

        self::assertNotNull($user);
        self::assertSame('amina@example.ma', $user->getEmail());
    }
}
