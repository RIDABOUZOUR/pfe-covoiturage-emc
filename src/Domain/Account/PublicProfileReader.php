<?php

namespace App\Domain\Account;

use App\Entity\User;
use App\Repository\BookingRepository;
use App\Repository\ReviewRepository;
use App\Repository\TripRepository;
use App\Repository\VehicleRepository;

/**
 * Construit le profil public d'un membre (US-26) : notes séparées comme conducteur et comme passager, trajets
 * effectués dans chaque rôle, trajets annulés comme conducteur (US-12).
 */
final readonly class PublicProfileReader
{
    public function __construct(
        private ReviewRepository $reviews,
        private TripRepository $trips,
        private BookingRepository $bookings,
        private VehicleRepository $vehicles,
    ) {
    }

    public function read(User $user, \DateTimeImmutable $now): PublicProfile
    {
        $ratings = $this->reviews->ratingsFor($user);
        $tripsAsDriver = $this->trips->countCompletedAsDriver($user, $now);
        $cancelled = $this->trips->countCancelledByDriver($user);

        return new PublicProfile(
            (int) $user->getId(),
            $user->getPublicName(),
            mb_strtoupper(mb_substr($user->getPublicName(), 0, 1)),
            $user->getCreatedAt(),
            $this->vehicles->ownerHasAny($user) || $tripsAsDriver > 0 || $cancelled > 0,
            $ratings['driver'],
            $ratings['passenger'],
            $tripsAsDriver,
            $this->bookings->countCompletedAsPassenger($user, $now),
            $cancelled,
        );
    }
}
