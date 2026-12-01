<?php

namespace App\Controller;

use App\Entity\Trip;
use App\Entity\User;
use App\Repository\TripRepository;
use App\Security\Voter\TripVoter;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * US-10 : l'espace conducteur. Pas besoin d'avoir encore un véhicule : un ancien conducteur garde son historique.
 */
#[IsGranted('IS_AUTHENTICATED')]
#[Route('/mes-trajets')]
final class DriverTripController extends AbstractController
{
    private const PER_PAGE = 10;

    #[Route('', name: 'app_driver_trips', methods: ['GET'])]
    public function index(Request $request, TripRepository $trips, ClockInterface $clock, #[CurrentUser] User $user): Response
    {
        $now = $clock->now();

        if ('historique' !== $request->query->getString('onglet')) {
            return $this->render('driver_trip/index.html.twig', [
                'tab' => 'upcoming',
                'trips' => $trips->findUpcomingForDriver($user, $now),
            ]);
        }

        $pages = max(1, (int) ceil($trips->countHistoryForDriver($user, $now) / self::PER_PAGE));
        $page = min($pages, max(1, $request->query->getInt('page', 1)));

        return $this->render('driver_trip/index.html.twig', [
            'tab' => 'history',
            'trips' => $trips->findHistoryForDriver($user, $now, $page, self::PER_PAGE),
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    #[Route('/{id}', name: 'app_driver_trip_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(TripVoter::MANAGE, 'trip')]
    public function show(Trip $trip): Response
    {
        return $this->render('driver_trip/show.html.twig', ['trip' => $trip]);
    }
}
