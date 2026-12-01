<?php

namespace App\Controller;

use App\Domain\Trip\InvalidTripPlan;
use App\Domain\Trip\PublishTrip;
use App\Domain\Trip\TripData;
use App\Domain\Trip\VehicleNotAvailable;
use App\Entity\User;
use App\Form\TripType;
use App\Security\Voter\DriverVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED')]
#[Route('/trajets')]
final class TripController extends AbstractController
{
    /**
     * US-08 : publier un trajet avec étapes. Il faut être conducteur, donc avoir un véhicule.
     */
    #[Route('/publier', name: 'app_trip_new', methods: ['GET', 'POST'])]
    public function new(Request $request, PublishTrip $publishTrip, #[CurrentUser] User $user): Response
    {
        if (!$this->isGranted(DriverVoter::IS_DRIVER)) {
            $this->addFlash('info', 'Enregistrez d\'abord un véhicule pour publier un trajet.');

            return $this->redirectToRoute('app_vehicle_new');
        }

        $data = TripData::blank();
        $form = $this->createForm(TripType::class, $data, ['driver' => $user]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $trip = $publishTrip($user, $data);
                $this->addFlash('success', 'Trajet publié : il est visible par les passagers.');

                return $this->redirectToRoute('app_driver_trip_show', ['id' => $trip->getId()]);
            } catch (VehicleNotAvailable $e) {
                $form->get('vehicle')->addError(new FormError($e->getMessage()));
            } catch (InvalidTripPlan $e) {
                // Le formulaire valide les mêmes règles : n'arrive que si l'heure de départ est passée entre-temps.
                foreach ($e->violations as $violation) {
                    $form->addError(new FormError((string) $violation->getMessage()));
                }
            }
        }

        return $this->render('trip/new.html.twig', ['form' => $form]);
    }
}
