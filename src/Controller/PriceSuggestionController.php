<?php

namespace App\Controller;

use App\Domain\Money\Dh;
use App\Domain\Routing\RouteLabel;
use App\Domain\Trip\SuggestedPrice;
use App\Domain\Trip\SuggestPrices;
use App\Entity\City;
use App\Repository\CityRepository;
use App\Security\Voter\DriverVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\DataTransformer\MoneyToLocalizedStringTransformer;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * US-28 : le bouton « Suggérer les prix » du formulaire de trajet demande ici un prix par tronçon, au clic seulement.
 * Le cache et la limite d'une demande par seconde sont dans le Router.
 */
#[IsGranted('IS_AUTHENTICATED')]
final class PriceSuggestionController extends AbstractController
{
    public const CSRF_TOKEN_ID = 'trip-price-suggest';

    private const MIN_CITIES = 2;
    private const MAX_CITIES = 8;

    #[Route('/trajets/prix-suggeres', name: 'app_trip_suggest_prices', methods: ['GET'])]
    public function __invoke(Request $request, CityRepository $cities, SuggestPrices $suggestPrices): JsonResponse
    {
        if (!$this->isGranted(DriverVoter::IS_DRIVER)) {
            return $this->json(['message' => 'Enregistrez d\'abord un véhicule pour publier un trajet.'], Response::HTTP_FORBIDDEN);
        }
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, (string) $request->headers->get('X-CSRF-Token'))) {
            return $this->json(['message' => 'La page a expiré. Rechargez-la puis réessayez.'], Response::HTTP_FORBIDDEN);
        }

        $route = $this->cities($request, $cities);
        if (null === $route) {
            return $this->json(['message' => 'Choisissez de 2 à 8 villes différentes.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $suggestions = $suggestPrices($route);
        // Même conversion que le champ prix (MoneyType) : la valeur s'insère telle quelle dans le formulaire.
        $toInput = new MoneyToLocalizedStringTransformer(2, false, \NumberFormatter::ROUND_HALFUP, 100, null, 'integer');
        $segments = array_map(static fn (?SuggestedPrice $s): ?array => null === $s ? null : [
            'priceCents' => $s->priceCents,
            'inputValue' => $toInput->transform($s->priceCents),
            'label' => \sprintf('Suggéré : %s (%s, %s)', Dh::format($s->priceCents), RouteLabel::distance($s->distanceM), RouteLabel::duration($s->durationS)),
        ], $suggestions);

        $missing = \count(array_filter($suggestions, static fn (?SuggestedPrice $s): bool => null === $s));

        return $this->json([
            'segments' => $segments,
            'message' => match (true) {
                0 === $missing => 'Prix suggérés ajoutés là où ils manquaient. Vous pouvez les modifier.',
                \count($suggestions) === $missing => 'Le calcul d\'itinéraire ne répond pas. Saisissez les prix à la main.',
                default => 'Certains tronçons n\'ont pas pu être calculés : saisissez leur prix à la main.',
            },
            'complete' => 0 === $missing,
        ]);
    }

    /**
     * Les villes demandées, dans l'ordre : de 2 à 8, existantes et différentes ; sinon null.
     *
     * @return list<City>|null
     */
    private function cities(Request $request, CityRepository $repository): ?array
    {
        $ids = $request->query->all('villes');
        if (\count($ids) < self::MIN_CITIES || \count($ids) > self::MAX_CITIES) {
            return null;
        }
        $ids = array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, array_values($ids));
        if (\in_array(0, $ids, true) || \count(array_unique($ids)) !== \count($ids)) {
            return null;
        }

        $found = [];
        foreach ($repository->findBy(['id' => $ids]) as $city) {
            $found[$city->getId()] = $city;
        }
        $route = [];
        foreach ($ids as $id) {
            if (!isset($found[$id])) {
                return null;
            }
            $route[] = $found[$id];
        }

        return $route;
    }
}
