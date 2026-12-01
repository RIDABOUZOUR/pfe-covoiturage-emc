<?php

namespace App\Repository;

use App\Domain\Booking\BookingStatus;
use App\Entity\Booking;
use App\Entity\Trip;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
     * Réservations confirmées d'un trajet, dans l'ordre de montée : passagers du conducteur (US-15), annulation (US-12).
     *
     * @return list<Booking>
     */
    public function findConfirmedForTrip(Trip $trip): array
    {
        /** @var list<Booking> $bookings */
        $bookings = $this->createQueryBuilder('b')
            ->addSelect('p')
            ->join('b.passenger', 'p')
            ->where('b.trip = :trip')
            ->andWhere('b.status = :confirmed')
            ->setParameter('trip', $trip)
            ->setParameter('confirmed', BookingStatus::Confirmed)
            ->orderBy('b.fromPosition', 'ASC')
            ->addOrderBy('b.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $bookings;
    }
}
