<?php

namespace App\Domain\Invoicing;

use App\Domain\Booking\BookingStatus;
use App\Domain\Payment\PaymentType;
use App\Entity\Invoice;
use App\Entity\InvoiceSequence;
use App\Entity\Payment;
use App\Repository\InvoiceRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * US-32 : émet la facture d'un débit ou l'avoir d'un remboursement. Idempotent : un paiement qui a déjà sa
 * pièce la renvoie telle quelle.
 *
 * Le numéro est attribué sous verrou de la ligne de série : continu et sans trou, par série et par année
 * (heure du Maroc). Appelé après l'enregistrement du paiement, jamais pendant la réservation : la course aux
 * places (US-18) n'attend pas le compteur.
 */
final readonly class IssueInvoice
{
    /**
     * @param array{name: string, address: string, ice: string} $issuer
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private InvoiceRepository $invoices,
        private ClockInterface $clock,
        #[Autowire(param: 'app.company')]
        private array $issuer,
    ) {
    }

    public function __invoke(Payment $payment): Invoice
    {
        return $this->entityManager->wrapInTransaction(function () use ($payment): Invoice {
            $existing = $this->invoices->findOneByPayment($payment);
            if (null !== $existing) {
                return $existing;
            }

            $type = PaymentType::Charge === $payment->getType() ? InvoiceType::Invoice : InvoiceType::CreditNote;
            $now = $this->clock->now();
            $year = (int) $now->setTimezone(new \DateTimeZone('Africa/Casablanca'))->format('Y');
            $number = \sprintf('%s-%d-%06d', $type->series(), $year, $this->nextNumber($type->series(), $year));

            $invoice = new Invoice($number, $type, $payment, $now, $this->snapshot($type, $payment));
            $this->entityManager->persist($invoice);
            $this->entityManager->flush();

            return $invoice;
        });
    }

    private function nextNumber(string $series, int $year): int
    {
        // Crée la ligne au premier numéro de l'année sans heurter une création concurrente, puis la verrouille.
        $this->entityManager->getConnection()->executeStatement(
            'INSERT IGNORE INTO invoice_sequence (series, year, last_number) VALUES (?, ?, 0)',
            [$series, $year],
        );
        $sequence = $this->entityManager->find(InvoiceSequence::class, ['series' => $series, 'year' => $year]);
        \assert($sequence instanceof InvoiceSequence);
        // Relue sous verrou : la valeur en mémoire peut dater d'un numéro précédent.
        $this->entityManager->refresh($sequence, LockMode::PESSIMISTIC_WRITE);

        return $sequence->next();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(InvoiceType $type, Payment $payment): array
    {
        $booking = $payment->getBooking();
        $passenger = $booking->getPassenger();
        $charge = $booking->getCharge();
        $chargeInvoice = InvoiceType::CreditNote === $type && null !== $charge ? $this->invoices->findOneByPayment($charge) : null;

        return [
            'issuer' => $this->issuer,
            'recipient' => ['name' => $passenger->getFullName(), 'email' => $passenger->getEmail()],
            'booking' => [
                'reference' => $booking->getReference(),
                'portion' => $booking->getPortion(),
                'fromAt' => $booking->getFromStop()->getDepartureAt()->format(\DATE_ATOM),
                'toAt' => $booking->getToStop()->getArrivalAt()->format(\DATE_ATOM),
                'seats' => $booking->getSeats(),
                'unitPriceCents' => intdiv($booking->getTotalPriceCents(), $booking->getSeats()),
                'totalCents' => $booking->getTotalPriceCents(),
            ],
            'payment' => [
                'reference' => $payment->getProviderRef(),
                'cardLast4' => $payment->getCardLast4(),
                'at' => $payment->getCreatedAt()->format(\DATE_ATOM),
            ],
            'reason' => match (true) {
                InvoiceType::Invoice === $type => null,
                BookingStatus::CancelledByDriver === $booking->getStatus() => 'Trajet annulé par le conducteur : remboursement de 100 %.',
                default => 'Annulation par le passager.',
            },
            'creditedNumber' => $chargeInvoice?->getNumber(),
            'amountCents' => $payment->getAmountCents(),
        ];
    }
}
