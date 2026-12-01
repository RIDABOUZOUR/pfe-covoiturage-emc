<?php

namespace App\Domain\Fleet;

use App\Entity\Vehicle;
use App\Repository\VehicleRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Le conducteur modifie l'un de ses véhicules (US-07). La propriété est vérifiée en amont par VehicleVoter.
 */
final readonly class UpdateVehicle
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private VehicleRepository $vehicles,
        private VehicleUsage $usage,
    ) {
    }

    /**
     * @throws PlateAlreadyRegistered  si l'immatriculation appartient à un autre véhicule
     * @throws SeatsBelowUpcomingOffer si un trajet à venir propose plus de places que le nouveau nombre
     */
    public function __invoke(Vehicle $vehicle, VehicleData $data): void
    {
        $plate = Plate::normalize((string) $data->plate);
        $seats = (int) $data->seats;

        $holder = $this->vehicles->findOneByPlate($plate);
        if (null !== $holder && $holder !== $vehicle) {
            throw new PlateAlreadyRegistered($plate);
        }

        $offered = $this->usage->maxSeatsOfferedOnUpcomingTrips($vehicle);
        if ($seats < $offered) {
            throw new SeatsBelowUpcomingOffer($offered);
        }

        $vehicle->setBrand(trim((string) $data->brand));
        $vehicle->setModel(trim((string) $data->model));
        $vehicle->setColor(trim((string) $data->color));
        $vehicle->setPlate($plate);
        $vehicle->setSeats($seats);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw new PlateAlreadyRegistered($plate, $e);
        }
    }
}
