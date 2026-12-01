<?php

namespace App\Domain\Fleet;

use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Supprime un véhicule, sauf s'il est prévu pour un trajet à venir (US-07).
 *
 * Un véhicule qui n'a que des trajets passés ou annulés est archivé au lieu d'être effacé (US-08),
 * pour garder l'historique. Utilisé par le propriétaire et par l'administrateur : mêmes règles.
 */
final readonly class DeleteVehicle
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private VehicleUsage $usage,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return bool true si le véhicule a été archivé plutôt qu'effacé
     *
     * @throws VehicleInUse si le véhicule est prévu pour un trajet à venir
     */
    public function __invoke(Vehicle $vehicle): bool
    {
        if ($this->usage->hasUpcomingTrip($vehicle)) {
            throw new VehicleInUse();
        }

        $archived = $this->usage->hasAnyTrip($vehicle);
        if ($archived) {
            $vehicle->archive($this->clock->now());
        } else {
            $this->entityManager->remove($vehicle);
        }

        $this->entityManager->flush();

        return $archived;
    }
}
