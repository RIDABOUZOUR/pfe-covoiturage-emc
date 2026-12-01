<?php

namespace App\Twig;

use App\Domain\Routing\RouteLabel;
use App\Domain\Trip\TripStatus;
use App\Entity\Trip;
use Psr\Clock\ClockInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 * {{ trip_state(trip) }} : où en est un trajet, pour le conducteur (US-10).
 * {{ trip.distanceM|km }} et {{ trip.durationS|drive_time }} : distance et durée par la route (US-28).
 *
 * Le statut « terminé » sera posé par la clôture automatique ; en attendant, un trajet publié
 * dont l'arrivée est passée s'affiche « Effectué ».
 */
final readonly class TripExtension
{
    public function __construct(private ClockInterface $clock)
    {
    }

    #[AsTwigFunction('trip_state')]
    public function state(Trip $trip): string
    {
        if (TripStatus::Published !== $trip->getStatus()) {
            return TripStatus::Cancelled === $trip->getStatus() ? 'Annulé' : 'Effectué';
        }

        $now = $this->clock->now();

        return match (true) {
            $trip->getArrivalAt() <= $now => 'Effectué',
            $trip->getDepartureAt() <= $now => 'En cours',
            default => 'À venir',
        };
    }

    #[AsTwigFilter('km')]
    public function km(int $meters): string
    {
        return RouteLabel::distance($meters);
    }

    #[AsTwigFilter('drive_time')]
    public function driveTime(int $seconds): string
    {
        return RouteLabel::duration($seconds);
    }
}
