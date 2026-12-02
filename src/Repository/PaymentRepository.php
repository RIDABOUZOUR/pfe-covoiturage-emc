<?php

namespace App\Repository;

use App\Entity\Invoice;
use App\Entity\Payment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Payment>
 */
class PaymentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Payment::class);
    }

    /**
     * US-32 : paiements sans facture ni avoir (émission échouée, ou antérieurs à US-32), du plus ancien au plus
     * récent.
     *
     * @return list<int>
     */
    public function findIdsWithoutInvoice(int $limit): array
    {
        return array_map(intval(...), $this->createQueryBuilder('p')
            ->select('p.id')
            ->leftJoin(Invoice::class, 'i', 'WITH', 'i.payment = p')
            ->where('i.id IS NULL')
            ->orderBy('p.createdAt', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult());
    }
}
