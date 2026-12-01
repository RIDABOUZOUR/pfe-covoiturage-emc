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
}
