<?php

namespace App\Repository;

use App\Entity\Booking;
use App\Entity\Invoice;
use App\Entity\Payment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Invoice>
 */
class InvoiceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invoice::class);
    }

    public function findOneByPayment(Payment $payment): ?Invoice
    {
        return $this->findOneBy(['payment' => $payment]);
    }

    /**
     * Facture puis avoir éventuel d'une réservation.
     *
     * @return list<Invoice>
     */
    public function findForBooking(Booking $booking): array
    {
        /** @var list<Invoice> $invoices */
        $invoices = $this->createQueryBuilder('i')
            ->join('i.payment', 'p')
            ->where('p.booking = :booking')
            ->setParameter('booking', $booking)
            ->orderBy('i.issuedAt', 'ASC')
            ->addOrderBy('i.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $invoices;
    }
}
