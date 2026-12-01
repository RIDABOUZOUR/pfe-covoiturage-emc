<?php

namespace App\Tests\Integration\Domain\Supervision;

use App\Domain\Account\CannotRevokeOwnAdminRole;
use App\Domain\Account\CorrectUser;
use App\Domain\Fleet\CorrectVehicle;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-06 : règles appliquées aux corrections faites par l'administrateur.
 */
final class SupervisionRulesTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testUnEmailDejaPrisEstRefuseMemeEcritAutrement(): void
    {
        UserFactory::createOne(['email' => 'amina@example.ma']);
        $user = UserFactory::createOne(['email' => 'karim@example.ma']);

        // Le formulaire retire les espaces avant la validation ; seule la casse diffère ici.
        $user->setEmail('Amina@Example.MA');

        self::assertSame(['email'], $this->violatedPaths($this->validate($user)));
    }

    public function testUnCompteNEstPasSonPropreDoublon(): void
    {
        $user = UserFactory::createOne(['email' => 'amina@example.ma']);

        $user->setEmail('AMINA@example.ma');

        self::assertCount(0, $this->validate($user));
    }

    public function testCorrectUserNormaliseLEmailEtLeTelephone(): void
    {
        $admin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        $user = UserFactory::createOne();
        $user->setEmail('  Karim@Example.MA ');
        $user->setPhone('07 11 22 33 44');

        self::getContainer()->get(CorrectUser::class)($user, $admin);

        self::assertSame('karim@example.ma', $user->getEmail());
        self::assertSame('+212711223344', $user->getPhone());
    }

    public function testUnAdministrateurNePeutPasSeRetirerSonPropreRole(): void
    {
        $admin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        $admin->setAdmin(false);

        try {
            self::getContainer()->get(CorrectUser::class)($admin, $admin);
            self::fail('Le retrait de son propre rôle aurait dû être refusé.');
        } catch (CannotRevokeOwnAdminRole) {
        }

        self::assertTrue($admin->isAdmin(), 'Le rôle est conservé.');
    }

    public function testUnAdministrateurPeutRetirerLeRoleDUnAutre(): void
    {
        $admin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        $other = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        $other->setAdmin(false);

        self::getContainer()->get(CorrectUser::class)($other, $admin);

        self::assertFalse($other->isAdmin());
    }

    public function testUneImmatriculationDejaPriseEstRefuseeMemeEcriteAutrement(): void
    {
        VehicleFactory::createOne(['plate' => '12345-A-6']);
        $vehicle = VehicleFactory::createOne(['plate' => '67890-B-1']);

        $vehicle->setPlate('12345 a 6');

        self::assertSame(['plate'], $this->violatedPaths($this->validate($vehicle)));
    }

    public function testUnVehiculeNEstPasSonPropreDoublon(): void
    {
        $vehicle = VehicleFactory::createOne(['plate' => '12345-A-6']);

        $vehicle->setPlate('12345 a 6');

        self::assertCount(0, $this->validate($vehicle));
    }

    public function testCorrectVehicleNormaliseLImmatriculation(): void
    {
        $vehicle = VehicleFactory::createOne(['plate' => '67890-B-1']);
        $vehicle->setPlate('11111 c 2');

        self::getContainer()->get(CorrectVehicle::class)($vehicle);

        self::assertSame('11111-C-2', $vehicle->getPlate());
    }

    private function validate(object $entity): ConstraintViolationListInterface
    {
        return self::getContainer()->get(ValidatorInterface::class)->validate($entity);
    }

    /**
     * @return list<string>
     */
    private function violatedPaths(ConstraintViolationListInterface $violations): array
    {
        $paths = [];
        foreach ($violations as $violation) {
            $paths[] = $violation->getPropertyPath();
        }

        return $paths;
    }
}
