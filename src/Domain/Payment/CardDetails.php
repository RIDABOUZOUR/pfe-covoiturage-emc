<?php

namespace App\Domain\Payment;

/**
 * Carte saisie pour payer une réservation (US-17), contrôlée avant tout appel à la banque.
 *
 * Le numéro ne quitte jamais la requête : il n'est ni enregistré, ni journalisé, ni réaffiché. Seuls les
 * 4 derniers chiffres sont conservés avec le paiement. __debugInfo le masque dans les dumps.
 */
final readonly class CardDetails
{
    private function __construct(
        private string $number,
        public int $expiryMonth,
        public int $expiryYear,
    ) {
    }

    /**
     * @param string $expiry MM/AA
     *
     * @throws InvalidCard
     */
    public static function fromInput(
        #[\SensitiveParameter] string $number,
        string $expiry,
        #[\SensitiveParameter] string $cvc,
        \DateTimeImmutable $now,
    ): self {
        $number = preg_replace('/[\s-]+/', '', $number) ?? '';
        if (1 !== preg_match('/^\d{13,19}$/', $number) || !self::passesLuhn($number)) {
            throw InvalidCard::number();
        }

        if (1 !== preg_match('#^\s*(\d{2})\s*/\s*(\d{2})\s*$#', $expiry, $parts) || (int) $parts[1] < 1 || (int) $parts[1] > 12) {
            throw InvalidCard::expiry();
        }
        $month = (int) $parts[1];
        $year = 2000 + (int) $parts[2];
        // Une carte reste valable jusqu'à la fin de son mois d'expiration, à l'heure du Maroc.
        $today = $now->setTimezone(new \DateTimeZone('Africa/Casablanca'));
        if ($year * 12 + $month < (int) $today->format('Y') * 12 + (int) $today->format('n')) {
            throw InvalidCard::expired();
        }

        if (1 !== preg_match('/^\d{3}$/', trim($cvc))) {
            throw InvalidCard::cvc();
        }

        return new self($number, $month, $year);
    }

    public function last4(): string
    {
        return substr($this->number, -4);
    }

    /** @return array{last4: string, expiry: string} */
    public function __debugInfo(): array
    {
        return ['last4' => $this->last4(), 'expiry' => \sprintf('%02d/%02d', $this->expiryMonth, $this->expiryYear % 100)];
    }

    private static function passesLuhn(string $digits): bool
    {
        $sum = 0;
        foreach (array_reverse(str_split($digits)) as $i => $digit) {
            $value = (int) $digit * (1 === $i % 2 ? 2 : 1);
            $sum += $value > 9 ? $value - 9 : $value;
        }

        return 0 === $sum % 10;
    }
}
