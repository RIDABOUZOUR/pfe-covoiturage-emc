<?php

namespace App\Domain\Payment;

use App\Entity\Payment;

/**
 * US-17 : paiement simulé. Une carte se terminant par 0002 est refusée, toutes les autres sont acceptées.
 * Les remboursements sont toujours acceptés. Rien ne sort de l'application.
 */
final class FakePaymentGateway implements PaymentGateway
{
    public const DECLINED_SUFFIX = '0002';

    public function charge(int $amountCents, CardDetails $card): string
    {
        if (self::DECLINED_SUFFIX === $card->last4()) {
            throw new PaymentDeclined();
        }

        return self::reference();
    }

    public function refund(Payment $charge, int $amountCents): string
    {
        return self::reference();
    }

    private static function reference(): string
    {
        return 'SIM-'.strtoupper(bin2hex(random_bytes(6)));
    }
}
