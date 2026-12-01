<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Vehicle>
 */
class VehicleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Vehicle::class);
    }

    /**
     * Le propriétaire a-t-il au moins un véhicule non archivé ? C'est la définition d'un conducteur (US-03).
     */
    public function ownerHasAny(User $owner): bool
    {
        return null !== $this->createQueryBuilder('v')
            ->select('1')
            ->where('v.owner = :owner')
            ->andWhere('v.archivedAt IS NULL')
            ->setParameter('owner', $owner)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @param string $plate immatriculation déjà normalisée
     */
    public function findOneByPlate(string $plate): ?Vehicle
    {
        return $this->findOneBy(['plate' => $plate]);
    }

    /**
     * « Mes véhicules » : uniquement ceux du propriétaire (US-07), sans les véhicules archivés (US-08).
     *
     * @return list<Vehicle>
     */
    public function findByOwner(User $owner): array
    {
        return $this->findBy(['owner' => $owner, 'archivedAt' => null], ['brand' => 'ASC', 'model' => 'ASC', 'id' => 'ASC']);
    }
}
