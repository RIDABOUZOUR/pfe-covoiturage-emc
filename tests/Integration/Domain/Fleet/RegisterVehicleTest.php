<?php

namespace App\Tests\Integration\Domain\Fleet;

use App\Domain\Fleet\PlateAlreadyRegistered;
use App\Domain\Fleet\RegisterVehicle;
use App\Domain\Fleet\VehicleData;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-03 / US-07 : règles appliquées par le service d'enregistrement d'un véhicule.
 */
final class RegisterVehicleTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLeVehiculeAppartientAuProprietaire(): void
    {
        $owner = UserFactory::createOne();

        $vehicle = $this->register($owner);

        self::assertSame($owner, $vehicle->getOwner());
        self::assertSame(4, $vehicle->getSeats());
    }

    public function testLImmatriculationEstNormalisee(): void
    {
        $vehicle = $this->register(UserFactory::createOne(), plate: '12345 a 6');

        self::assertSame('12345-A-6', $vehicle->getPlate());
    }

    public function testUneImmatriculationDejaEnregistreeEstRefuseeMemeEcriteAutrement(): void
    {
        VehicleFactory::createOne(['plate' => '12345-A-6']);

        $this->expectException(PlateAlreadyRegistered::class);
        $this->register(UserFactory::createOne(), plate: '12345 a 6');
    }

    private function register(User $owner, string $plate = '67890-B-1'): Vehicle
    {
        $data = new VehicleData();
        $data->brand = 'Dacia';
        $data->model = 'Logan';
        $data->color = 'Gris';
        $data->plate = $plate;
        $data->seats = 4;

        return self::getContainer()->get(RegisterVehicle::class)($owner, $data);
    }
}
