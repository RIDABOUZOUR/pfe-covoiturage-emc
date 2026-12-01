<?php

namespace App\Domain\Trip;

use App\Entity\User;
use App\Repository\TripRepository;
use Psr\Clock\ClockInterface;

/**
 * Recherche de trajets par un passager (US-13).
 *
 * Pour chaque trajet trouvé : horaires de montée et de descente, prix de la portion et places restantes,
 * c'est-à-dire le minimum des places libres sur les tronçons couverts.
 */
final readonly class SearchTrips
{
    public function __construct(
        private TripRepository $trips,
        private PortionQuoter $quoter,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param User|null $viewer utilisateur connecté, dont les propres trajets sont exclus
     */
    public function __invoke(SearchCriteria $criteria, ?User $viewer = null): SearchResult
    {
        \assert(null !== $criteria->seats);
        $now = $this->clock->now();

        $matches = array_map(
            fn (array $row): TripMatch => new TripMatch($row['trip'], $this->quoter->quote($row['trip'], $row['from'], $row['to'], $criteria->seats)),
            $this->trips->searchBoardings($criteria, $now, $viewer),
        );
        if ([] !== $matches) {
            return new SearchResult($matches);
        }

        return new SearchResult([], $this->trips->nextBoardingAfter($criteria, $criteria->dayEnd(), $now, $viewer));
    }
}
