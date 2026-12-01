<?php

namespace App\Controller;

use App\Domain\Trip\SearchCriteria;
use App\Domain\Trip\SearchTrips;
use App\Entity\User;
use App\Form\SearchTripType;
use App\Repository\ReviewRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * US-13 : rechercher un trajet, ouvert aux visiteurs.
 */
final class SearchController extends AbstractController
{
    #[Route('/recherche', name: 'app_search', methods: ['GET'])]
    public function __invoke(Request $request, SearchTrips $searchTrips, ClockInterface $clock, ReviewRepository $reviews, #[CurrentUser] ?User $user): Response
    {
        $criteria = new SearchCriteria();
        $criteria->date = $clock->now()->setTimezone(new \DateTimeZone(SearchCriteria::TIMEZONE));
        $form = $this->createForm(SearchTripType::class, $criteria, ['action' => $this->generateUrl('app_search')]);

        // Sans paramètres (lien du menu), on affiche le formulaire vide plutôt que des erreurs.
        $result = null;
        if ($request->query->has('depart')) {
            $form->handleRequest($request);
            if ($form->isValid()) {
                $result = $searchTrips($criteria, $user);
            }
        }

        return $this->render('search/index.html.twig', [
            'form' => $form,
            'criteria' => $criteria,
            'result' => $result,
            // US-24 : note moyenne des conducteurs de la page, en une requête.
            'ratings' => null === $result ? [] : $reviews->driverRatings(array_values(array_unique(
                array_map(static fn ($match): User => $match->trip->getDriver(), $result->matches),
                \SORT_REGULAR,
            ))),
        ], new Response(status: $form->isSubmitted() && !$form->isValid() ? 422 : 200));
    }
}
