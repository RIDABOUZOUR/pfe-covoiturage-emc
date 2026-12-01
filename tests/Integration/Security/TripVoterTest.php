<?php

namespace App\Tests\Integration\Security;

use App\Entity\Trip;
use App\Entity\User;
use App\Security\Voter\TripVoter;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-04 / US-10 : seul le conducteur d'un trajet accède à sa gestion.
 */
final class TripVoterTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLeConducteurGereSonTrajet(): void
    {
        $driver = UserFactory::createOne();
        $trip = TripFactory::createOne(['vehicle' => VehicleFactory::createOne(['owner' => $driver])]);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($driver, $trip));
    }

    public function testUnAutreUtilisateurNeGerePasLeTrajet(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(UserFactory::createOne(), TripFactory::createOne()));
    }

    public function testUnAdministrateurNeContournePasLaRegle(): void
    {
        $admin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($admin, TripFactory::createOne()));
    }

    private function vote(User $user, Trip $trip): int
    {
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());

        return self::getContainer()->get(TripVoter::class)->vote($token, $trip, [TripVoter::MANAGE]);
    }
}
