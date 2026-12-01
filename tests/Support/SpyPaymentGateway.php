<?php

namespace App\Tests\Support;

use App\Domain\Payment\CardDetails;
use App\Domain\Payment\FakePaymentGateway;
use App\Domain\Payment\PaymentGateway;
use App\Entity\Payment;

/**
 * Banque simulée qui note ses appels, et peut exécuter une action juste après un débit accepté
 * (pour provoquer un échec d'écriture et vérifier le remboursement).
 */
final class SpyPaymentGateway implements PaymentGateway
{
    /** @var list<int> */
    public array $charges = [];
    /** @var list<int> */
    public array $refunds = [];

    /** @param (\Closure(): void)|null $afterCharge */
    public function __construct(private readonly ?\Closure $afterCharge = null)
    {
    }

    public function charge(int $amountCents, CardDetails $card): string
    {
        $reference = (new FakePaymentGateway())->charge($amountCents, $card);
        $this->charges[] = $amountCents;
        if (null !== $this->afterCharge) {
            ($this->afterCharge)();
        }

        return $reference;
    }

    public function refund(Payment $charge, int $amountCents): string
    {
        $this->refunds[] = $amountCents;

        return (new FakePaymentGateway())->refund($charge, $amountCents);
    }
}
