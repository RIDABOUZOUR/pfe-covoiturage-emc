<?php

namespace App\Twig;

use App\Domain\Money\Dh;
use App\Domain\Trip\SegmentPricer;
use App\Entity\Trip;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 * Montants dans les templates : {{ cents|dh }} et {{ trip_price(trip, montée, descente)|dh }} (US-09).
 */
final readonly class MoneyExtension
{
    public function __construct(private SegmentPricer $pricer)
    {
    }

    #[AsTwigFilter('dh')]
    public function dh(int $cents): string
    {
        return Dh::format($cents);
    }

    /**
     * Prix par place, en centimes, de la portion from → to (par défaut le trajet complet).
     */
    #[AsTwigFunction('trip_price')]
    public function tripPrice(Trip $trip, int $from = 0, ?int $to = null): int
    {
        return $this->pricer->priceFor($trip, $from, $to ?? \count($trip->getStops()) - 1);
    }
}
