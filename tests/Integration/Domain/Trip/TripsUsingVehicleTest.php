<?php

namespace App\Tests\Integration\Domain\Trip;

use App\Domain\Fleet\DeleteVehicle;
use App\Domain\Fleet\SeatsBelowUpcomingOffer;
use App\Domain\Fleet\UpdateVehicle;
use App\Domain\Fleet\VehicleData;
use App\Domain\Fleet\VehicleInUse;
use App\Domain\Geography\CityInUse;
use App\Domain\Geography\DeleteCity;
use App\Domain\Trip\PublishTrip;
use App\Domain\Trip\StopData;
use App\Domain\Trip\TripData;
use App\Domain\Trip\TripStatus;
use App\Domain\Trip\VehicleNotAvailable;
use App\Entity\Vehicle;
use App\Repository\CityRepository;
use App\Repository\VehicleRepository;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\VehicleFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-07 / US-08 : ce que les trajets interdisent sur les véhicules et les villes, avec de vrais trajets.
 */
final class TripsUsingVehicleTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private \DateTimeImmutable $now;
    private Vehicle $vehicle;

    protected function setUp(): void
    {
        self::bootKernel();
        static::mockTime('2026-12-01 10:00:00+01:00');
        $this->now = new \DateTimeImmutable('2026-12-01 10:00:00+01:00');
        $this->vehicle = VehicleFactory::createOne(['seats' => 4]);
    }

    public function testUnVehiculePrevuPourUnTrajetAVenirNePeutPasEtreSupprime(): void
    {
        $this->tripStartingAt('+1 day');

        $this->expectException(VehicleInUse::class);
        $this->delete();
    }

    public function testUnTrajetEnCoursBloqueAussiLaSuppression(): void
    {
        // Départ il y a 1 heure, arrivée dans 1 heure (étapes espacées de 2 heures).
        $this->tripStartingAt('-1 hour');

        $this->expectException(VehicleInUse::class);
        $this->delete();
    }

    public function testUnVehiculeQuiNAQueDesTrajetsPassesEstArchiveEtNonEfface(): void
    {
        $this->tripStartingAt('-3 days');
        $owner = $this->vehicle->getOwner();

        self::assertTrue($this->delete(), 'Le véhicule est archivé.');

        $vehicles = self::getContainer()->get(VehicleRepository::class);
        $reloaded = $vehicles->find($this->vehicle->getId());
        self::assertNotNull($reloaded, 'Le véhicule reste lié à l\'historique.');
        self::assertTrue($reloaded->isArchived());
        self::assertSame([], $vehicles->findByOwner($owner), 'Il disparaît de « Mes véhicules ».');
        self::assertFalse($vehicles->ownerHasAny($owner), 'Il ne compte plus pour être conducteur.');
    }

    public function testUnTrajetAnnuleNeBloquePasLaSuppressionMaisLeVehiculeEstArchive(): void
    {
        $this->tripStartingAt('+1 day', TripStatus::Cancelled);

        self::assertTrue($this->delete());
    }

    public function testUnVehiculeSansTrajetEstEfface(): void
    {
        $id = $this->vehicle->getId();

        self::assertFalse($this->delete());
        self::assertNull(self::getContainer()->get(VehicleRepository::class)->find($id));
    }

    public function testOnNePublieJamaisAvecUnVehiculeArchive(): void
    {
        $this->vehicle->archive($this->now);
        $data = new TripData();
        $data->vehicle = $this->vehicle;
        $data->seats = 2;
        $data->stops = [
            StopData::of(CityFactory::createOne(), $this->now->modify('+1 day')),
            StopData::of(CityFactory::createOne(), $this->now->modify('+1 day 3 hours'), 10_000),
        ];

        $this->expectException(VehicleNotAvailable::class);
        self::getContainer()->get(PublishTrip::class)($this->vehicle->getOwner(), $data);
    }

    public function testOnNePeutPasPasserSousLesPlacesDUnTrajetAVenir(): void
    {
        $this->tripStartingAt('+1 day', seats: 3);

        $this->expectException(SeatsBelowUpcomingOffer::class);
        $this->updateSeats(2);
    }

    public function testOnPeutReduireLesPlacesSiLeSeulTrajetEstPasse(): void
    {
        $this->tripStartingAt('-3 days', seats: 4);

        $this->updateSeats(1);

        self::assertSame(1, $this->vehicle->getSeats());
    }

    public function testUneVilleUtiliseeParUnTrajetNePeutPasEtreSupprimee(): void
    {
        $city = CityFactory::createOne(['name' => 'Essaouira']);
        TripFactory::new()->through([CityFactory::createOne(), $city], $this->now->modify('-10 days'))->create(['vehicle' => $this->vehicle]);

        try {
            self::getContainer()->get(DeleteCity::class)($city);
            self::fail('La suppression aurait dû être refusée.');
        } catch (CityInUse) {
        }

        self::getContainer()->get('doctrine')->getManager()->clear();
        self::assertNotNull(self::getContainer()->get(CityRepository::class)->findOneBySlug('essaouira'));
    }

    private function tripStartingAt(string $offset, TripStatus $status = TripStatus::Published, int $seats = 2): void
    {
        TripFactory::new()
            ->through([CityFactory::createOne(), CityFactory::createOne()], $this->now->modify($offset))
            ->create(['vehicle' => $this->vehicle, 'status' => $status, 'totalSeats' => $seats]);
    }

    private function delete(): bool
    {
        return self::getContainer()->get(DeleteVehicle::class)($this->vehicle);
    }

    private function updateSeats(int $seats): void
    {
        $data = VehicleData::fromVehicle($this->vehicle);
        $data->seats = $seats;
        self::getContainer()->get(UpdateVehicle::class)($this->vehicle, $data);
    }
}
