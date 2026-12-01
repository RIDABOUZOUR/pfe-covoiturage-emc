<?php

namespace App\Domain\Fleet;

use App\Entity\Vehicle;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Enregistre les corrections d'un véhicule faites par un administrateur, déjà validées (US-06).
 */
final readonly class CorrectVehicle
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private VehicleUsage $usage,
    ) {
    }

    /**
     * @throws PlateAlreadyRegistered  si un autre véhicule a pris cette immatriculation entre-temps
     * @throws SeatsBelowUpcomingOffer si un trajet à venir propose plus de places que le nouveau nombre (US-07)
     */
    public function __invoke(Vehicle $vehicle): void
    {
        $offered = $this->usage->maxSeatsOfferedOnUpcomingTrips($vehicle);
        if ($vehicle->getSeats() < $offered) {
            throw new SeatsBelowUpcomingOffer($offered);
        }

        $vehicle->setPlate(Plate::normalize($vehicle->getPlate()));
        $vehicle->setBrand(trim($vehicle->getBrand()));
        $vehicle->setModel(trim($vehicle->getModel()));
        $vehicle->setColor(trim($vehicle->getColor()));

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw new PlateAlreadyRegistered($vehicle->getPlate(), $e);
        }
    }
}
