<?php

namespace App\Controller;

use App\Domain\Trip\PortionQuoter;
use App\Domain\Trip\SearchCriteria;
use App\Domain\Trip\TripMapReader;
use App\Domain\Trip\TripStatus;
use App\Entity\Trip;
use App\Repository\ReviewRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * US-14 : fiche publique d'un trajet, ouverte aux visiteurs.
 *
 * La portion choisie passe par l'adresse (?montee=i&descente=j&places=n) : le serveur en affiche le prix et
 * les places restantes. Un trajet annulé ou parti garde sa fiche, avec un bandeau et sans choix de portion.
 */
final class TripPageController extends AbstractController
{
    #[Route('/trajets/{id}', name: 'app_trip_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function __invoke(Trip $trip, Request $request, PortionQuoter $quoter, ClockInterface $clock, ReviewRepository $reviews, TripMapReader $maps): Response
    {
        $boardingOptions = $quoter->boardingOptions($trip, $clock->now());
        $last = \count($trip->getStops()) - 1;
        $seats = max(1, min(SearchCriteria::MAX_SEATS, $request->query->getInt('places', 1)));
        $from = $request->query->has('montee') ? $request->query->getInt('montee') : ($boardingOptions[0] ?? 0);
        $to = $request->query->has('descente') ? $request->query->getInt('descente') : $last;

        $quote = null;
        $portionError = null;
        if ([] !== $boardingOptions) {
            if (\in_array($from, $boardingOptions, true) && $to > $from && $to <= $last) {
                $quote = $quoter->quote($trip, $from, $to, $seats);
            } else {
                $portionError = 'Choisissez une descente après la montée.';
            }
        }

        return $this->render('trip/show.html.twig', [
            'trip' => $trip,
            'banner' => match (true) {
                TripStatus::Cancelled === $trip->getStatus() => 'Ce trajet a été annulé.',
                [] === $boardingOptions => 'Ce trajet est déjà parti.',
                default => null,
            },
            'boarding_options' => $boardingOptions,
            'from' => $from,
            'to' => $to,
            'seats' => $seats,
            'max_seats' => SearchCriteria::MAX_SEATS,
            'quote' => $quote,
            'portion_error' => $portionError,
            'driver_rating' => $reviews->driverRatings([$trip->getDriver()])[(int) $trip->getDriver()->getId()] ?? null,
            'map' => $maps->read($trip),
        ]);
    }
}
