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
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @throws PlateAlreadyRegistered si un autre véhicule a pris cette immatriculation entre-temps
     */
    public function __invoke(Vehicle $vehicle): void
    {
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
