<?php

namespace App\Tests\Integration\Command;

use App\Repository\UserRepository;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-04 : la commande app:user:promote crée un administrateur (accès au back-office).
 */
final class PromoteUserCommandTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLaCommandeDonneLeRoleAdministrateur(): void
    {
        UserFactory::createOne(['email' => 'admin@example.ma']);

        $tester = $this->command();
        $tester->execute(['email' => 'Admin@Example.ma']);

        $tester->assertCommandIsSuccessful();
        $user = self::getContainer()->get(UserRepository::class)->findOneByEmail('admin@example.ma');
        self::assertNotNull($user);
        self::assertContains('ROLE_ADMIN', $user->getRoles());
        self::assertContains('ROLE_USER', $user->getRoles());
    }

    public function testUnEmailInconnuDonneUneErreurClaire(): void
    {
        $tester = $this->command();
        $tester->execute(['email' => 'inconnu@example.ma']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Aucun compte avec l\'email « inconnu@example.ma ».', $tester->getDisplay());
    }

    private function command(): CommandTester
    {
        $application = new Application(self::bootKernel());

        return new CommandTester($application->find('app:user:promote'));
    }
}
