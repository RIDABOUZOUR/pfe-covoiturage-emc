<?php

namespace App\Domain\Trip;

use App\Domain\Routing\RoutePlanner;
use App\Entity\City;

/**
 * US-28 : prix suggéré pour chaque tronçon d'un trajet, d'après la distance par la route.
 */
final readonly class SuggestPrices
{
    public function __construct(
        private RoutePlanner $planner,
        private PriceSuggester $suggester,
    ) {
    }

    /**
     * @param list<City> $cities les villes du trajet, dans l'ordre
     *
     * @return list<SuggestedPrice|null> un élément par tronçon ; estimé si l'itinéraire a échoué (US-30), null si une
     *                                   ville n'a pas de position
     */
    public function __invoke(array $cities): array
    {
        return array_map(
            fn ($leg): ?SuggestedPrice => null === $leg ? null : new SuggestedPrice($this->suggester->suggestCents($leg->distanceM), $leg->distanceM, $leg->durationS, $leg->estimated),
            $this->planner->legs($cities),
        );
    }
}
