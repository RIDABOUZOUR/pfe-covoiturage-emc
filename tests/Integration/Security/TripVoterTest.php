<?php

namespace App\Tests\Integration\Security;

use App\Domain\Trip\TripStatus;
use App\Entity\Trip;
use App\Entity\User;
use App\Security\Voter\TripVoter;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-04 / US-10 : seul le conducteur d'un trajet accède à sa gestion.
 * US-11 / US-12 : il ne le modifie ou ne l'annule que s'il est publié et pas encore parti.
 */
final class TripVoterTest extends KernelTestCase
{
    use ClockSensitiveTrait;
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

    /**
     * @return iterable<string, array{string}>
     */
    public static function changeAttributes(): iterable
    {
        yield 'modifier' => [TripVoter::EDIT];
        yield 'annuler' => [TripVoter::CANCEL];
    }

    #[DataProvider('changeAttributes')]
    public function testLeConducteurModifieOuAnnuleSonTrajetAvantLeDepart(string $attribute): void
    {
        static::mockTime('2026-12-01 10:00:00+00:00');
        [$driver, $trip] = $this->tripDepartingAt('2026-12-01 10:01:00+00:00');

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($driver, $trip, $attribute));
    }

    #[DataProvider('changeAttributes')]
    public function testUnTrajetPartiNeChangePlusMaisResteConsultable(string $attribute): void
    {
        static::mockTime('2026-12-01 10:00:00+00:00');
        [$driver, $trip] = $this->tripDepartingAt('2026-12-01 10:00:00+00:00');

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($driver, $trip, $attribute));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($driver, $trip, TripVoter::MANAGE));
    }

    #[DataProvider('changeAttributes')]
    public function testUnTrajetAnnuleNeChangePlus(string $attribute): void
    {
        static::mockTime('2026-12-01 10:00:00+00:00');
        [$driver, $trip] = $this->tripDepartingAt('2026-12-03 10:00:00+00:00', TripStatus::Cancelled);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($driver, $trip, $attribute));
    }

    #[DataProvider('changeAttributes')]
    public function testUnAutreUtilisateurNeChangePasLeTrajet(string $attribute): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(UserFactory::createOne(), TripFactory::createOne(), $attribute));
    }

    /**
     * @return array{User, Trip}
     */
    private function tripDepartingAt(string $departure, TripStatus $status = TripStatus::Published): array
    {
        $driver = UserFactory::createOne();
        $trip = TripFactory::new()
            ->through([CityFactory::createOne(), CityFactory::createOne()], new \DateTimeImmutable($departure))
            ->create(['vehicle' => VehicleFactory::createOne(['owner' => $driver]), 'status' => $status]);

        return [$driver, $trip];
    }

    private function vote(User $user, Trip $trip, string $attribute = TripVoter::MANAGE): int
    {
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());

        return self::getContainer()->get(TripVoter::class)->vote($token, $trip, [$attribute]);
    }
}
