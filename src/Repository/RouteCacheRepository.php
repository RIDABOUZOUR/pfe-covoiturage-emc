<?php

namespace App\Repository;

use App\Domain\Routing\RouteLeg;
use App\Entity\RouteCache;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RouteCache>
 */
class RouteCacheRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RouteCache::class);
    }

    public function findOneByKey(string $key): ?RouteCache
    {
        return $this->findOneBy(['keyHash' => RouteCache::hash($key)]);
    }

    /**
     * Conserve un itinéraire par une requête SQL directe, et non par l'EntityManager : on écrit souvent pendant
     * une publication (US-08, US-11), et un flush enregistrerait aussi le trajet en cours. Une demande
     * simultanée qui a déjà conservé le même tronçon gagne, sans erreur.
     */
    public function store(string $key, ?RouteLeg $leg, \DateTimeImmutable $fetchedAt): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            'INSERT INTO route_cache (key_hash, distance_m, duration_s, geometry, fetched_at) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE id = id',
            [
                RouteCache::hash($key),
                $leg?->distanceM,
                $leg?->durationS,
                null === $leg ? null : json_encode($leg->geometry, \JSON_THROW_ON_ERROR),
                $fetchedAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            ],
        );
    }
}
