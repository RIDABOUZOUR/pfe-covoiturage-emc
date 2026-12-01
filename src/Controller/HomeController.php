<?php

namespace App\Controller;

use App\Repository\TripRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    /**
     * US-08 : les prochains trajets publiés, en attendant la recherche (US-13).
     */
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function __invoke(TripRepository $trips, ClockInterface $clock): Response
    {
        return $this->render('home/index.html.twig', [
            'trips' => $trips->findUpcomingPublished($clock->now()),
        ]);
    }
}
