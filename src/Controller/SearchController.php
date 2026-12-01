<?php

namespace App\Controller;

use App\Domain\Trip\SearchCriteria;
use App\Domain\Trip\SearchTrips;
use App\Entity\User;
use App\Form\SearchTripType;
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
    public function __invoke(Request $request, SearchTrips $searchTrips, ClockInterface $clock, #[CurrentUser] ?User $user): Response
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
        ], new Response(status: $form->isSubmitted() && !$form->isValid() ? 422 : 200));
    }
}
