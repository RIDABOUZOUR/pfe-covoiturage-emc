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
            'estimated' => $s->estimated,
            'label' => null === $s->durationS
                ? \sprintf("Suggéré : %s (≈\u{00A0}%s, estimation à vol d'oiseau)", Dh::format($s->priceCents), RouteLabel::distance($s->distanceM))
                : \sprintf('Suggéré : %s (%s, %s)', Dh::format($s->priceCents), RouteLabel::distance($s->distanceM), RouteLabel::duration($s->durationS)),
        ], $suggestions);

        $missing = \count(array_filter($suggestions, static fn (?SuggestedPrice $s): bool => null === $s));
        $estimated = \count(array_filter($suggestions, static fn (?SuggestedPrice $s): bool => null !== $s && $s->estimated));

        return $this->json([
            'segments' => $segments,
            'message' => match (true) {
                $missing > 0 => 'Certaines villes n\'ont pas de position : saisissez le prix de ces tronçons à la main.',
                $estimated > 0 => 'Le calcul d\'itinéraire n\'a pas abouti : certains prix sont estimés à vol d\'oiseau. Vérifiez-les.',
                default => 'Prix suggérés ajoutés là où ils manquaient. Vous pouvez les modifier.',
            },
            'complete' => 0 === $missing && 0 === $estimated,
            'estimated' => $estimated > 0,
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
