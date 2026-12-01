<?php

namespace App\Repository;

use App\Domain\Trip\SearchCriteria;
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
     * US-13 : montées possibles pour une recherche, triées par heure de montée.
     *
     * La ville de départ et la ville d'arrivée peuvent être des étapes intermédiaires, dans cet ordre. La montée
     * tombe dans le jour demandé et n'est pas passée ; chaque tronçon de la portion a assez de places libres.
     *
     * @return list<array{trip: Trip, from: int, to: int}> trajets avec leurs étapes complètes, et positions de montée et de descente
     */
    public function searchBoardings(SearchCriteria $criteria, \DateTimeImmutable $now, ?User $viewer, int $limit = 50): array
    {
        $qb = $this->boardingsQuery($criteria, $now, $viewer)
            ->andWhere('f.departureAt >= :dayStart')
            ->andWhere('f.departureAt < :dayEnd')
            ->setParameter('dayStart', $criteria->dayStart())
            ->setParameter('dayEnd', $criteria->dayEnd())
            ->setMaxResults($limit);

        /** @var list<array{tripId: int|string, fromPosition: int|string, toPosition: int|string}> $rows */
        $rows = $qb->getQuery()->getArrayResult();
        if ([] === $rows) {
            return [];
        }

        // Les étapes et tronçons sont chargés à part : une jointure filtrée ne remplirait les collections qu'à moitié.
        $trips = [];
        foreach ($this->createQueryBuilder('t')
            ->addSelect('st', 'sg', 'd', 'v')
            ->join('t.stops', 'st')
            ->join('t.segments', 'sg')
            ->join('t.driver', 'd')
            ->join('t.vehicle', 'v')
            ->where('t.id IN (:ids)')
            ->setParameter('ids', array_column($rows, 'tripId'))
            ->getQuery()
            ->getResult() as $trip) {
            $trips[$trip->getId()] = $trip;
        }

        return array_map(static fn (array $row): array => [
            'trip' => $trips[(int) $row['tripId']],
            'from' => (int) $row['fromPosition'],
            'to' => (int) $row['toPosition'],
        ], $rows);
    }

    /**
     * US-13 : heure de la première montée possible à partir de $after, pour suggérer un autre jour.
     */
    public function nextBoardingAfter(SearchCriteria $criteria, \DateTimeImmutable $after, \DateTimeImmutable $now, ?User $viewer): ?\DateTimeImmutable
    {
        $row = $this->boardingsQuery($criteria, $now, $viewer)
            ->select('f.departureAt AS boardingAt')
            ->andWhere('f.departureAt >= :after')
            ->setParameter('after', $after->setTimezone(new \DateTimeZone('UTC')))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        if (!\is_array($row) || !$row['boardingAt'] instanceof \DateTimeImmutable) {
            return null;
        }

        return $row['boardingAt'];
    }

    private function boardingsQuery(SearchCriteria $criteria, \DateTimeImmutable $now, ?User $viewer): QueryBuilder
    {
        $qb = $this->createQueryBuilder('t')
            ->select('t.id AS tripId', 'f.position AS fromPosition', 'a.position AS toPosition')
            ->join('t.stops', 'f', 'WITH', 'f.city = :from')
            ->join('t.stops', 'a', 'WITH', 'a.city = :to AND a.position > f.position')
            ->where('t.status = :published')
            ->andWhere('f.departureAt > :now')
            ->andWhere('NOT EXISTS (SELECT 1 FROM App\\Entity\\TripSegment sg WHERE sg.trip = t AND sg.position >= f.position AND sg.position < a.position AND sg.capacity - sg.seatsBooked < :seats)')
            ->setParameter('from', $criteria->from)
            ->setParameter('to', $criteria->to)
            ->setParameter('published', TripStatus::Published)
            ->setParameter('now', $now->setTimezone(new \DateTimeZone('UTC')))
            ->setParameter('seats', $criteria->seats)
            ->orderBy('f.departureAt', 'ASC')
            ->addOrderBy('t.id', 'ASC');

        if (null !== $viewer) {
            $qb->andWhere('t.driver <> :viewer')->setParameter('viewer', $viewer);
        }

        return $qb;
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
     * US-29 : trajets publiés dont l'itinéraire n'a pas été calculé (de démonstration, ville sans position) ;
     * US-30 : et ceux dont la distance n'est qu'estimée (publiés pendant une panne d'OSRM).
     *
     * @return list<int>
     */
    public function findIdsWithoutRoute(int $limit): array
    {
        /** @var list<int> $ids */
        $ids = array_map(intval(...), $this->createQueryBuilder('t')
            ->select('t.id')
            ->where('t.status = :published')
            ->andWhere('t.distanceM IS NULL OR t.distanceEstimated = true')
            ->setParameter('published', TripStatus::Published)
            ->orderBy('t.departureAt', 'ASC')
            ->addOrderBy('t.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult());

        return $ids;
    }

    /**
     * US-23 : identifiants des trajets publiés dont toutes les étapes sont arrivées (arrivée <= maintenant),
     * à clore, du plus ancien départ au plus récent. Les trajets annulés ou déjà clos ne sont jamais repris.
     *
     * @return list<int>
     */
    public function findIdsToComplete(\DateTimeImmutable $now, int $limit): array
    {
        /** @var list<int> $ids */
        $ids = array_map(intval(...), $this->createQueryBuilder('t')
            ->select('t.id')
            ->where('t.status = :published')
            ->andWhere(\sprintf('NOT EXISTS (%s)', self::NOT_ARRIVED_STOP))
            ->setParameter('published', TripStatus::Published)
            ->setParameter('now', $now->setTimezone(new \DateTimeZone('UTC')))
            ->orderBy('t.departureAt', 'ASC')
            ->addOrderBy('t.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult());

        return $ids;
    }

    /**
     * US-26 : trajets effectués comme conducteur, avec la même définition que « Effectué » à l'affichage :
     * clos (US-23), ou publiés dont toutes les étapes sont arrivées. Les trajets annulés ne comptent pas.
     */
    public function countCompletedAsDriver(User $driver, \DateTimeImmutable $now): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->where('t.driver = :driver')
            ->andWhere(\sprintf('t.status = :completed OR (t.status = :published AND NOT EXISTS (%s))', self::NOT_ARRIVED_STOP))
            ->setParameter('driver', $driver)
            ->setParameter('completed', TripStatus::Completed)
            ->setParameter('published', TripStatus::Published)
            ->setParameter('now', $now->setTimezone(new \DateTimeZone('UTC')))
            ->getQuery()
            ->getSingleScalarResult();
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
