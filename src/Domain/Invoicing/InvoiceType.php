<?php

namespace App\Domain\Invoicing;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * US-32 : une facture pour un débit, un avoir pour un remboursement. Chaque type a sa série de numéros.
 */
enum InvoiceType: string implements TranslatableInterface
{
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';

    public function series(): string
    {
        return match ($this) {
            self::Invoice => 'FA',
            self::CreditNote => 'AV',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Invoice => 'Facture',
            self::CreditNote => 'Avoir',
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
