<?php

namespace App\Repository;

use App\Domain\Trip\TripStatus;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Trip>
 */
class TripRepository extends ServiceEntityRepository
{
    private const NOT_ARRIVED_STOP = 'SELECT 1 FROM App\\Entity\\TripStop na WHERE na.trip = t AND na.arrivalAt > :now';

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

    /**
     * Places proposées sur les trajets publiés de ce véhicule dont l'arrivée n'est pas passée (en cours ou à venir).
     *
     * @return list<int>
     */
    public function seatsOnUnfinishedTrips(Vehicle $vehicle, \DateTimeImmutable $now): array
    {
        $qb = $this->createQueryBuilder('t')
            ->select('t.totalSeats')
            ->distinct()
            ->where('t.vehicle = :vehicle')
            ->setParameter('vehicle', $vehicle);
        $this->onlyUnfinished($qb, $now);

        /** @var list<int|string> $seats */
        $seats = $qb->getQuery()->getSingleColumnResult();

        return array_map(intval(...), $seats);
    }

    /**
     * US-10 : trajets du conducteur en cours ou à venir, du plus proche au plus lointain.
     *
     * @return list<Trip>
     */
    public function findUpcomingForDriver(User $driver, \DateTimeImmutable $now): array
    {
        $qb = $this->createQueryBuilder('t')
            ->where('t.driver = :driver')
            ->setParameter('driver', $driver)
            ->orderBy('t.departureAt', 'ASC')
            ->addOrderBy('t.id', 'ASC');
        $this->onlyUnfinished($qb, $now);

        /** @var list<Trip> $trips */
        $trips = $qb->getQuery()->getResult();

        return $trips;
    }

    /**
     * US-10 : historique du conducteur (trajets arrivés, annulés ou terminés), du plus récent au plus ancien.
     *
     * @return list<Trip>
     */
    public function findHistoryForDriver(User $driver, \DateTimeImmutable $now, int $page = 1, int $perPage = 10): array
    {
        /** @var list<Trip> $trips */
        $trips = $this->historyQuery($driver, $now)
            ->orderBy('t.departureAt', 'DESC')
            ->addOrderBy('t.id', 'DESC')
            ->setFirstResult(max(0, $page - 1) * $perPage)
            ->setMaxResults($perPage)
            ->getQuery()
            ->getResult();

        return $trips;
    }

    public function countHistoryForDriver(User $driver, \DateTimeImmutable $now): int
    {
        return (int) $this->historyQuery($driver, $now)
            ->select('COUNT(t.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    private function historyQuery(User $driver, \DateTimeImmutable $now): QueryBuilder
    {
        return $this->createQueryBuilder('t')
            ->where('t.driver = :driver')
            ->andWhere(\sprintf('t.status <> :published OR NOT EXISTS (%s)', self::NOT_ARRIVED_STOP))
            ->setParameter('driver', $driver)
            ->setParameter('published', TripStatus::Published)
            ->setParameter('now', $now->setTimezone(new \DateTimeZone('UTC')));
    }

    /**
     * « En cours ou à venir » : publié, et au moins une étape dont l'arrivée n'est pas passée.
     * Même définition pour le garde-fou des véhicules (US-07) et l'espace conducteur (US-10).
     */
    private function onlyUnfinished(QueryBuilder $qb, \DateTimeImmutable $now): void
    {
        $qb->andWhere('t.status = :published')
            ->andWhere(\sprintf('EXISTS (%s)', self::NOT_ARRIVED_STOP))
            ->setParameter('published', TripStatus::Published)
            ->setParameter('now', $now->setTimezone(new \DateTimeZone('UTC')));
    }

    /**
     * US-12 : nombre de trajets annulés par le conducteur, affiché dans son espace puis sur son profil public (US-26).
     */
    public function countCancelledByDriver(User $driver): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->where('t.driver = :driver')
            ->andWhere('t.status = :cancelled')
            ->setParameter('driver', $driver)
            ->setParameter('cancelled', TripStatus::Cancelled)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function vehicleHasAnyTrip(Vehicle $vehicle): bool
    {
        return null !== $this->createQueryBuilder('t')
            ->select('1')
            ->where('t.vehicle = :vehicle')
            ->setParameter('vehicle', $vehicle)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
