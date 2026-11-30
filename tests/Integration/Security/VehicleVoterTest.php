<?php

namespace App\Tests\Integration\Security;

use App\Entity\User;
use App\Entity\Vehicle;
use App\Security\Voter\VehicleVoter;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-04 : seul le propriétaire d'un véhicule peut le modifier ou le supprimer.
 */
final class VehicleVoterTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    /**
     * @return iterable<string, array{string}>
     */
    public static function attributes(): iterable
    {
        yield 'modifier' => [VehicleVoter::EDIT];
        yield 'supprimer' => [VehicleVoter::DELETE];
    }

    #[DataProvider('attributes')]
    public function testLeProprietaireAgitSurSonVehicule(string $attribute): void
    {
        $owner = UserFactory::createOne();
        $vehicle = VehicleFactory::createOne(['owner' => $owner]);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($owner, $vehicle, $attribute));
    }

    #[DataProvider('attributes')]
    public function testUnAutreUtilisateurNAgitPasSurLeVehicule(string $attribute): void
    {
        $vehicle = VehicleFactory::createOne(['owner' => UserFactory::createOne()]);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(UserFactory::createOne(), $vehicle, $attribute));
    }

    #[DataProvider('attributes')]
    public function testUnAdministrateurNeContournePasLaPropriete(string $attribute): void
    {
        $vehicle = VehicleFactory::createOne(['owner' => UserFactory::createOne()]);
        $admin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($admin, $vehicle, $attribute));
    }

    private function vote(User $user, Vehicle $vehicle, string $attribute): int
    {
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());

        return self::getContainer()->get(VehicleVoter::class)->vote($token, $vehicle, [$attribute]);
    }
}
