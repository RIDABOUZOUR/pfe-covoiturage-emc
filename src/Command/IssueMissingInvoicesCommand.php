<?php

namespace App\Command;

use App\Domain\Invoicing\IssueInvoice;
use App\Entity\Payment;
use App\Repository\PaymentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * US-32 : émet les factures et avoirs manquants (émission échouée, paiements de démonstration ou antérieurs à
 * US-32). Idempotente : un paiement qui a déjà sa pièce n'en reçoit pas une seconde.
 */
#[AsCommand(name: 'app:invoices:issue', description: 'Émet les factures et avoirs des paiements qui n\'en ont pas')]
final readonly class IssueMissingInvoicesCommand
{
    public function __construct(
        private PaymentRepository $payments,
        private IssueInvoice $issue,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Affiche les paiements concernés sans rien émettre')] bool $dryRun = false,
        #[Option(description: 'Nombre maximal de paiements traités')] int $limit = 500,
    ): int {
        $ids = $this->payments->findIdsWithoutInvoice(max(1, $limit));
        if ([] === $ids) {
            $io->success('Tous les paiements ont leur facture ou leur avoir.');

            return Command::SUCCESS;
        }

        if ($dryRun) {
            $io->note(\sprintf('%d paiement(s) sans facture ni avoir. Rien n\'a été émis (--dry-run).', \count($ids)));

            return Command::SUCCESS;
        }

        $failed = 0;
        foreach ($ids as $id) {
            $payment = $this->entityManager->find(Payment::class, $id);
            if (null === $payment) {
                continue;
            }
            try {
                $invoice = ($this->issue)($payment);
                $io->writeln(\sprintf('%s : réservation %s, %s', $invoice->getNumber(), $payment->getBooking()->getReference(), $invoice->getType()->label()));
            } catch (\Throwable $e) {
                ++$failed;
                $io->warning(\sprintf('Paiement #%d : %s', $id, $e->getMessage()));
            }
        }
        $io->success(\sprintf('%d pièce(s) émise(s), %d en échec.', \count($ids) - $failed, $failed));

        return 0 === $failed ? Command::SUCCESS : Command::FAILURE;
    }
}
