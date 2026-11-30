<?php

namespace App\Tests\Integration\Security;

use App\Entity\User;
use App\Security\Voter\DriverVoter;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-03 : on devient conducteur en enregistrant son premier véhicule.
 */
final class DriverVoterTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testUnUtilisateurSansVehiculeNEstPasConducteur(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(UserFactory::createOne()));
    }

    public function testUnUtilisateurAvecUnVehiculeEstConducteur(): void
    {
        $user = UserFactory::createOne();
        VehicleFactory::createOne(['owner' => $user]);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($user));
    }

    public function testLeVehiculeDUnAutreUtilisateurNeComptePas(): void
    {
        VehicleFactory::createOne(['owner' => UserFactory::createOne()]);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(UserFactory::createOne()));
    }

    private function vote(User $user): int
    {
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());

        return self::getContainer()->get(DriverVoter::class)->vote($token, null, [DriverVoter::IS_DRIVER]);
    }
}
