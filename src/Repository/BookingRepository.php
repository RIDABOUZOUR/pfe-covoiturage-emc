<?php

namespace App\Repository;

use App\Domain\Booking\BookingStatus;
use App\Domain\Trip\TripStatus;
use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Booking>
 */
class BookingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Booking::class);
    }

    public function findOneByIdempotencyKey(string $key): ?Booking
    {
        return $this->findOneBy(['idempotencyKey' => $key]);
    }

    /**
     * Passagers d'un trajet pour son conducteur (US-15) : réservations confirmées ou effectuées (US-23), dans
     * l'ordre de montée. Un trajet clos garde ainsi ses passagers, que le conducteur peut noter (US-25).
     *
     * @return list<Booking>
     */
    public function findPassengersForTrip(Trip $trip): array
    {
        /** @var list<Booking> $bookings */
        $bookings = $this->createQueryBuilder('b')
            ->addSelect('p')
            ->join('b.passenger', 'p')
            ->where('b.trip = :trip')
            ->andWhere('b.status IN (:statuses)')
            ->setParameter('trip', $trip)
            ->setParameter('statuses', [BookingStatus::Confirmed, BookingStatus::Completed])
            ->orderBy('b.fromPosition', 'ASC')
            ->addOrderBy('b.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $bookings;
    }

    /**
     * Réservations confirmées d'un trajet, dans l'ordre de montée : passagers du conducteur (US-15), annulation (US-12).
     *
     * @return list<Booking>
     */
    public function findConfirmedForTrip(Trip $trip): array
    {
        return $this->findForTripWithStatus($trip, BookingStatus::Confirmed);
    }

    /**
     * US-31 : les réservations annulées par l'annulation du trajet, pour prévenir leurs passagers.
     *
     * @return list<Booking>
     */
    public function findCancelledByDriverForTrip(Trip $trip): array
    {
        return $this->findForTripWithStatus($trip, BookingStatus::CancelledByDriver);
    }

    /**
     * @return list<Booking>
     */
    private function findForTripWithStatus(Trip $trip, BookingStatus $status): array
    {
        /** @var list<Booking> $bookings */
        $bookings = $this->createQueryBuilder('b')
            ->addSelect('p')
            ->join('b.passenger', 'p')
            ->where('b.trip = :trip')
            ->andWhere('b.status = :status')
            ->setParameter('trip', $trip)
            ->setParameter('status', $status)
            ->orderBy('b.fromPosition', 'ASC')
            ->addOrderBy('b.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $bookings;
    }

    /**
     * US-21 : réservations à venir du passager. Confirmées, sur un trajet publié, dont l'étape de descente n'est pas
     * passée : un trajet en cours reste à venir. De la montée la plus proche à la plus lointaine.
     *
     * @return list<Booking>
     */
    public function findUpcomingForPassenger(User $passenger, \DateTimeImmutable $now): array
    {
        /** @var list<Booking> $bookings */
        $bookings = $this->passengerQuery($passenger, $now)
            ->andWhere(self::UPCOMING)
            ->orderBy('f.departureAt', 'ASC')
            ->addOrderBy('b.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $bookings;
    }

    /**
     * US-21 : historique du passager, tout ce qui n'est pas à venir : annulées (même avant la date), terminées,
     * ou confirmées dont la descente est passée. De la montée la plus récente à la plus ancienne.
     *
     * @return list<Booking>
     */
    public function findHistoryForPassenger(User $passenger, \DateTimeImmutable $now, int $page = 1, int $perPage = 10): array
    {
        /** @var list<Booking> $bookings */
        $bookings = $this->passengerQuery($passenger, $now)
            ->andWhere(\sprintf('NOT (%s)', self::UPCOMING))
            ->orderBy('f.departureAt', 'DESC')
            ->addOrderBy('b.id', 'DESC')
            ->setFirstResult(max(0, $page - 1) * $perPage)
            ->setMaxResults($perPage)
            ->getQuery()
            ->getResult();

        return $bookings;
    }

    public function countHistoryForPassenger(User $passenger, \DateTimeImmutable $now): int
    {
        return (int) $this->passengerQuery($passenger, $now)
            ->select('COUNT(b.id)')
            ->andWhere(\sprintf('NOT (%s)', self::UPCOMING))
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * US-26 : trajets effectués comme passager, une réservation comptant pour un trajet. Même définition que
     * « Effectuée » à l'affichage : close (US-23), ou confirmée sur un trajet publié dont la descente est passée.
     */
    public function countCompletedAsPassenger(User $passenger, \DateTimeImmutable $now): int
    {
        return (int) $this->createQueryBuilder('b')
            ->select('COUNT(b.id)')
            ->join('b.trip', 't')
            ->join('b.toStop', 'a')
            ->where('b.passenger = :passenger')
            ->andWhere('b.status = :completed OR (b.status = :confirmed AND t.status = :published AND a.arrivalAt <= :now)')
            ->setParameter('passenger', $passenger)
            ->setParameter('completed', BookingStatus::Completed)
            ->setParameter('confirmed', BookingStatus::Confirmed)
            ->setParameter('published', TripStatus::Published)
            ->setParameter('now', $now->setTimezone(new \DateTimeZone('UTC')))
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Même définition de « à venir » pour les deux onglets : chaque réservation est dans exactement un. */
    private const UPCOMING = 'b.status = :confirmed AND t.status = :published AND a.arrivalAt > :now';

    /** Trajet, étapes, villes et conducteur chargés en une requête : la liste n'en déclenche pas d'autres. */
    private function passengerQuery(User $passenger, \DateTimeImmutable $now): QueryBuilder
    {
        return $this->createQueryBuilder('b')
            ->addSelect('t', 'f', 'a', 'fc', 'ac', 'd')
            ->join('b.trip', 't')
            ->join('t.driver', 'd')
            ->join('b.fromStop', 'f')
            ->join('f.city', 'fc')
            ->join('b.toStop', 'a')
            ->join('a.city', 'ac')
            ->where('b.passenger = :passenger')
            ->setParameter('passenger', $passenger)
            ->setParameter('confirmed', BookingStatus::Confirmed)
            ->setParameter('published', TripStatus::Published)
            ->setParameter('now', $now->setTimezone(new \DateTimeZone('UTC')));
    }
}
