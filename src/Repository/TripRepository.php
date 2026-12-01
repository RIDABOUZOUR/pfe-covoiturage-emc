<?php

namespace App\Repository;

use App\Domain\Trip\TripStatus;
use App\Entity\Trip;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Trip>
 */
class TripRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Trip::class);
    }

    /**
     * Trajets publiés dont le départ n'est pas passé, du plus proche au plus lointain (US-08).
     * Base de la recherche d'US-13.
     *
     * @return list<Trip>
     */
    public function findUpcomingPublished(\DateTimeImmutable $now, int $limit = 10): array
    {
        /* @var list<Trip> */
        return $this->createQueryBuilder('t')
            ->addSelect('d')
            ->join('t.driver', 'd')
            ->where('t.status = :published')
            ->andWhere('t.departureAt > :now')
            ->setParameter('published', TripStatus::Published)
            ->setParameter('now', $now->setTimezone(new \DateTimeZone('UTC')))
            ->orderBy('t.departureAt', 'ASC')
            ->addOrderBy('t.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
