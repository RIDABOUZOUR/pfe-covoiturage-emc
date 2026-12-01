<?php

namespace App\Repository;

use App\Domain\Review\ReviewDirection;
use App\Entity\Booking;
use App\Entity\Review;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Review>
 */
class ReviewRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Review::class);
    }

    public function findOneFor(Booking $booking, ReviewDirection $direction): ?Review
    {
        return $this->findOneBy(['booking' => $booking, 'direction' => $direction]);
    }

    /**
     * Avis laissés sur ces réservations, indexés par id de réservation puis par sens (une requête).
     *
     * @param list<Booking> $bookings
     *
     * @return array<int, array<string, Review>>
     */
    public function findForBookings(array $bookings): array
    {
        if ([] === $bookings) {
            return [];
        }
        /** @var list<Review> $reviews */
        $reviews = $this->createQueryBuilder('r')
            ->where('r.booking IN (:bookings)')
            ->setParameter('bookings', $bookings)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($reviews as $review) {
            $indexed[(int) $review->getBooking()->getId()][$review->getDirection()->value] = $review;
        }

        return $indexed;
    }

    /**
     * Note moyenne comme conducteur (avis passager → conducteur seulement) et nombre d'avis, pour plusieurs
     * conducteurs en une requête (recherche, fiche d'un trajet). Un conducteur sans avis est absent du résultat.
     *
     * @param list<User> $drivers
     *
     * @return array<int, array{average: float, count: int}> indexé par id du conducteur
     */
    public function driverRatings(array $drivers): array
    {
        if ([] === $drivers) {
            return [];
        }
        /** @var list<array{driver: int|string, average: float|string, count: int|string}> $rows */
        $rows = $this->createQueryBuilder('r')
            ->select('IDENTITY(r.target) AS driver, AVG(r.rating) AS average, COUNT(r.id) AS count')
            ->where('r.target IN (:drivers)')
            ->andWhere('r.direction = :direction')
            ->setParameter('drivers', $drivers)
            ->setParameter('direction', ReviewDirection::PassengerToDriver)
            ->groupBy('r.target')
            ->getQuery()
            ->getArrayResult();

        $ratings = [];
        foreach ($rows as $row) {
            $ratings[(int) $row['driver']] = ['average' => round((float) $row['average'], 1), 'count' => (int) $row['count']];
        }

        return $ratings;
    }

    /**
     * US-26 : notes moyennes d'un membre, comme conducteur et comme passager, calculées séparément (une requête).
     *
     * @return array{driver: ?array{average: float, count: int}, passenger: ?array{average: float, count: int}}
     */
    public function ratingsFor(User $user): array
    {
        /** @var list<array{direction: ReviewDirection|string, average: float|string, count: int|string}> $rows */
        $rows = $this->createQueryBuilder('r')
            ->select('r.direction AS direction, AVG(r.rating) AS average, COUNT(r.id) AS count')
            ->where('r.target = :user')
            ->setParameter('user', $user)
            ->groupBy('r.direction')
            ->getQuery()
            ->getArrayResult();

        $ratings = ['driver' => null, 'passenger' => null];
        foreach ($rows as $row) {
            $direction = $row['direction'] instanceof ReviewDirection ? $row['direction'] : ReviewDirection::from($row['direction']);
            $key = ReviewDirection::PassengerToDriver === $direction ? 'driver' : 'passenger';
            $ratings[$key] = ['average' => round((float) $row['average'], 1), 'count' => (int) $row['count']];
        }

        return $ratings;
    }

    /**
     * US-26 : avis reçus par un membre, dans les deux sens, du plus récent au plus ancien. L'auteur, la réservation
     * et les villes de la portion sont chargés en une requête.
     *
     * @return list<Review>
     */
    public function findReceived(User $user, int $page = 1, int $perPage = 10): array
    {
        /** @var list<Review> $reviews */
        $reviews = $this->createQueryBuilder('r')
            ->addSelect('au', 'b', 'f', 'fc', 'a', 'ac')
            ->join('r.author', 'au')
            ->join('r.booking', 'b')
            ->join('b.fromStop', 'f')
            ->join('f.city', 'fc')
            ->join('b.toStop', 'a')
            ->join('a.city', 'ac')
            ->where('r.target = :user')
            ->setParameter('user', $user)
            ->orderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->setFirstResult(max(0, $page - 1) * $perPage)
            ->setMaxResults($perPage)
            ->getQuery()
            ->getResult();

        return $reviews;
    }

    public function countReceived(User $user): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.target = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
