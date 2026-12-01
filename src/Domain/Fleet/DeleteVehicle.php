<?php

namespace App\Domain\Fleet;

use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Supprime un véhicule, sauf s'il est prévu pour un trajet à venir (US-07).
 *
 * Utilisé par le propriétaire et par l'administrateur : les mêmes règles valent pour les deux.
 * US-08 : un véhicule qui n'a que des trajets passés sera archivé au lieu d'être supprimé.
 */
final readonly class DeleteVehicle
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private VehicleUsage $usage,
    ) {
    }

    /**
     * @throws VehicleInUse si le véhicule est prévu pour un trajet à venir
     */
    public function __invoke(Vehicle $vehicle): void
    {
        if ($this->usage->hasUpcomingTrip($vehicle)) {
            throw new VehicleInUse();
        }

        $this->entityManager->remove($vehicle);
        $this->entityManager->flush();
    }
}
