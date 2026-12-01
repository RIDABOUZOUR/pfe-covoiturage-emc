<?php

namespace App\Repository;

use App\Entity\GeocodeCache;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GeocodeCache>
 */
class GeocodeCacheRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GeocodeCache::class);
    }

    public function findOneByQuery(string $query): ?GeocodeCache
    {
        return $this->findOneBy(['queryHash' => GeocodeCache::hash($query)]);
    }
}
