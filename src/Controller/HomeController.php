<?php

namespace App\Controller;

use App\Domain\Trip\SearchCriteria;
use App\Form\SearchTripType;
use App\Repository\TripRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    /**
     * US-13 : le formulaire de recherche, puis les prochains trajets publiés (US-08).
     */
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function __invoke(TripRepository $trips, ClockInterface $clock): Response
    {
        $criteria = new SearchCriteria();
        $criteria->date = $clock->now()->setTimezone(new \DateTimeZone(SearchCriteria::TIMEZONE));

        return $this->render('home/index.html.twig', [
            'search' => $this->createForm(SearchTripType::class, $criteria, ['action' => $this->generateUrl('app_search')]),
            'trips' => $trips->findUpcomingPublished($clock->now()),
        ]);
    }
}
