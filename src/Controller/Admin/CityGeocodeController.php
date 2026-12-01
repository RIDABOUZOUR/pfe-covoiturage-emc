<?php

namespace App\Controller\Admin;

use App\Domain\Geography\Geocoder;
use App\Domain\Geography\GeocodingUnavailable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * US-27 : le bouton « Localiser » du formulaire Ville demande ici la position d'une ville, au clic seulement.
 * Le cache et la limite d'une demande par seconde sont dans le Geocoder.
 */
#[IsGranted('ROLE_ADMIN')]
final class CityGeocodeController extends AbstractController
{
    public const CSRF_TOKEN_ID = 'city-geocode';

    #[Route('/admin/villes/localiser', name: 'admin_city_geocode', methods: ['GET'])]
    public function __invoke(Request $request, Geocoder $geocoder): JsonResponse
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, (string) $request->headers->get('X-CSRF-Token'))) {
            return $this->json(['message' => 'La page a expiré. Rechargez-la puis réessayez.'], Response::HTTP_FORBIDDEN);
        }
        $name = trim($request->query->getString('nom'));
        if ('' === $name || mb_strlen($name) > 100) {
            return $this->json(['message' => 'Saisissez le nom de la ville (100 caractères au plus).'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $point = $geocoder->geocode($name);
        } catch (GeocodingUnavailable $e) {
            return $this->json(['message' => $e->getMessage()], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        if (null === $point) {
            return $this->json(['found' => false, 'message' => 'Aucune ville de ce nom trouvée au Maroc. Saisissez la position à la main.']);
        }

        return $this->json(['found' => true, 'latitude' => $point->latitude, 'longitude' => $point->longitude, 'displayName' => $point->displayName]);
    }
}
