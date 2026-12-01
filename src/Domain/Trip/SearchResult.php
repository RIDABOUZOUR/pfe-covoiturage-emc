<?php

namespace App\Domain\Trip;

/**
 * Résultats d'une recherche (US-13), et, s'il n'y en a aucun, l'heure de la prochaine montée possible.
 */
final readonly class SearchResult
{
    /**
     * @param list<TripMatch> $matches
     */
    public function __construct(
        public array $matches,
        public ?\DateTimeImmutable $nextBoardingAt = null,
    ) {
    }
}
