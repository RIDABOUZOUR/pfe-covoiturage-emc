<?php

namespace App\Domain\Geography;

use App\Entity\City;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Supprime une ville, sauf si un trajet l'utilise (US-05).
 *
 * La garantie vient de la base : la clé étrangère trip_stop.city_id (ON DELETE RESTRICT, ajoutée avec US-08)
 * refuse la suppression, et ce service la traduit en erreur métier.
 */
final readonly class DeleteCity
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @throws CityInUse
     */
    public function __invoke(City $city): void
    {
        $this->entityManager->remove($city);

        try {
            $this->entityManager->flush();
        } catch (ForeignKeyConstraintViolationException $e) {
            throw new CityInUse($city->getName(), $e);
        }
    }
}
