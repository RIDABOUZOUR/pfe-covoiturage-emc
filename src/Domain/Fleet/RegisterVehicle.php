<?php

namespace App\Domain\Fleet;

use App\Entity\User;
use App\Entity\Vehicle;
use App\Repository\VehicleRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Enregistre un véhicule pour son propriétaire. Le premier véhicule fait de lui un conducteur (US-03).
 */
final readonly class RegisterVehicle
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private VehicleRepository $vehicles,
    ) {
    }

    /**
     * @throws PlateAlreadyRegistered si l'immatriculation, une fois normalisée, existe déjà
     */
    public function __invoke(User $owner, VehicleData $data): Vehicle
    {
        $plate = Plate::normalize((string) $data->plate);

        if (null !== $this->vehicles->findOneByPlate($plate)) {
            throw new PlateAlreadyRegistered($plate);
        }

        $vehicle = new Vehicle(
            owner: $owner,
            brand: trim((string) $data->brand),
            model: trim((string) $data->model),
            color: trim((string) $data->color),
            plate: $plate,
            seats: (int) $data->seats,
        );

        $this->entityManager->persist($vehicle);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            // Deux enregistrements simultanés de la même plaque : la contrainte unique tranche.
            throw new PlateAlreadyRegistered($plate, $e);
        }

        return $vehicle;
    }
}
