<?php

namespace App\Tests\Integration\Domain\Fleet;

use App\Domain\Fleet\CorrectVehicle;
use App\Domain\Fleet\DeleteVehicle;
use App\Domain\Fleet\PlateAlreadyRegistered;
use App\Domain\Fleet\SeatsBelowUpcomingOffer;
use App\Domain\Fleet\UpdateVehicle;
use App\Domain\Fleet\VehicleData;
use App\Domain\Fleet\VehicleInUse;
use App\Domain\Fleet\VehicleUsage;
use App\Entity\Vehicle;
use App\Repository\VehicleRepository;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use App\Tests\Support\StubVehicleUsage;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-07 : modifier et supprimer ses véhicules.
 *
 * Le garde-fou VehicleUsage est simulé ici ; les mêmes règles sont testées avec de vrais trajets
 * dans App\Tests\Integration\Domain\Trip\TripsUsingVehicleTest (US-08).
 */
final class ManageVehicleTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLaModificationNormaliseLImmatriculation(): void
    {
        $vehicle = VehicleFactory::createOne(['plate' => '67890-B-1']);

        $this->update($vehicle, ['plate' => '11111 c 2', 'brand' => '  Renault ']);

        self::assertSame('11111-C-2', $vehicle->getPlate());
        self::assertSame('Renault', $vehicle->getBrand());
    }

    public function testLaModificationRefuseLImmatriculationDUnAutreVehicule(): void
    {
        VehicleFactory::createOne(['plate' => '12345-A-6']);
        $vehicle = VehicleFactory::createOne(['plate' => '67890-B-1']);

        $this->expectException(PlateAlreadyRegistered::class);
        $this->update($vehicle, ['plate' => '12345 a 6']);
    }

    public function testLaModificationAccepteDeGarderSaPropreImmatriculation(): void
    {
        $vehicle = VehicleFactory::createOne(['plate' => '67890-B-1', 'seats' => 4]);

        $this->update($vehicle, ['plate' => '67890 b 1', 'seats' => 5]);

        self::assertSame(5, $vehicle->getSeats());
    }

    public function testLeConducteurNePeutPasPasserSousLesPlacesProposeesSurUnTrajetAVenir(): void
    {
        $vehicle = VehicleFactory::createOne(['seats' => 4]);

        try {
            $this->update($vehicle, ['seats' => 2], new StubVehicleUsage(offeredSeats: 3));
            self::fail('La réduction aurait dû être refusée.');
        } catch (SeatsBelowUpcomingOffer $e) {
            self::assertSame(3, $e->offeredSeats);
        }

        self::assertSame(4, $this->reload($vehicle)->getSeats());
    }

    public function testLeConducteurPeutReduireJusquAuxPlacesProposees(): void
    {
        $vehicle = VehicleFactory::createOne(['seats' => 4]);

        $this->update($vehicle, ['seats' => 3], new StubVehicleUsage(offeredSeats: 3));

        self::assertSame(3, $vehicle->getSeats());
    }

    public function testLAdministrateurNePeutPasNonPlusPasserSousLesPlacesProposees(): void
    {
        $vehicle = VehicleFactory::createOne(['seats' => 4]);
        $vehicle->setSeats(2);

        $this->expectException(SeatsBelowUpcomingOffer::class);
        (new CorrectVehicle($this->entityManager(), new StubVehicleUsage(offeredSeats: 3)))($vehicle);
    }

    public function testUnVehiculePrevuPourUnTrajetAVenirNePeutPasEtreSupprime(): void
    {
        $vehicle = VehicleFactory::createOne();

        try {
            (new DeleteVehicle($this->entityManager(), new StubVehicleUsage(offeredSeats: 3), self::getContainer()->get(ClockInterface::class)))($vehicle);
            self::fail('La suppression aurait dû être refusée.');
        } catch (VehicleInUse) {
        }

        self::assertNotNull($this->vehicles()->find($vehicle->getId()));
    }

    public function testSupprimerSonDernierVehiculeRendLeCompteSimplePassager(): void
    {
        $owner = UserFactory::createOne();
        $vehicle = VehicleFactory::createOne(['owner' => $owner]);
        $id = $vehicle->getId();

        self::getContainer()->get(DeleteVehicle::class)($vehicle);

        self::assertNull($this->vehicles()->find($id));
        self::assertFalse($this->vehicles()->ownerHasAny($owner));
    }

    /**
     * @param array<string, string|int> $changes
     */
    private function update(Vehicle $vehicle, array $changes, VehicleUsage $usage = new StubVehicleUsage(offeredSeats: 0)): void
    {
        $data = VehicleData::fromVehicle($vehicle);
        foreach ($changes as $field => $value) {
            $data->{$field} = $value;
        }

        (new UpdateVehicle($this->entityManager(), $this->vehicles(), $usage))($vehicle, $data);
    }

    private function reload(Vehicle $vehicle): Vehicle
    {
        $this->entityManager()->clear();
        $reloaded = $this->vehicles()->find($vehicle->getId());
        self::assertNotNull($reloaded);

        return $reloaded;
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function vehicles(): VehicleRepository
    {
        return self::getContainer()->get(VehicleRepository::class);
    }
}
