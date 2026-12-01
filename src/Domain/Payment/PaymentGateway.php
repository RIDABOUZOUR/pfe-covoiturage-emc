<?php

namespace App\Domain\Payment;

use App\Entity\Payment;

/**
 * Banque de paiement (docs/diagrams/03-services-domaine.drawio). Seule FakePaymentGateway existe : l'énoncé
 * demande un paiement simulé, aucune vraie transaction n'a lieu.
 */
interface PaymentGateway
{
    /**
     * @return string référence de la transaction
     *
     * @throws PaymentDeclined si la banque refuse
     */
    public function charge(int $amountCents, CardDetails $card): string;

    /**
     * @return string référence du remboursement
     */
    public function refund(Payment $charge, int $amountCents): string;
}
