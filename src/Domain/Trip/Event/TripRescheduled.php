<?php

namespace App\Domain\Trip\Event;

use App\Entity\Trip;

/**
 * US-11 : les horaires d'un trajet réservé ont été décalés. Déclenché après l'enregistrement.
 *
 * US-31 : PassengerEmailListener prévient par email chaque passager dont la portion a bougé.
 */
final readonly class TripRescheduled
{
    /**
     * @param array<int, \DateTimeImmutable> $previousTimes anciens horaires, par position d'étape
     */
    public function __construct(
        public Trip $trip,
        public array $previousTimes,
    ) {
    }
}
