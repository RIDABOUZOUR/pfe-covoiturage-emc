<?php

namespace App\Domain\Account;

/**
 * US-26 : ce que le profil public montre d'un membre. Lecture seule, et volontairement sans l'entité User :
 * ni email, ni téléphone, ni nom de famille complet ne peuvent arriver jusqu'à la page.
 */
final readonly class PublicProfile
{
    /**
     * @param ?array{average: float, count: int} $driverRating    note comme conducteur, null sans avis
     * @param ?array{average: float, count: int} $passengerRating note comme passager, null sans avis
     */
    public function __construct(
        public int $id,
        public string $publicName,
        public string $initial,
        public \DateTimeImmutable $memberSince,
        public bool $isDriver,
        public ?array $driverRating,
        public ?array $passengerRating,
        public int $tripsAsDriver,
        public int $tripsAsPassenger,
        public int $cancelledAsDriver,
    ) {
    }
}
