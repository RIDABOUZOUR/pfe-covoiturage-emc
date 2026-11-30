<?php

namespace App\Controller;

use App\Domain\Fleet\PlateAlreadyRegistered;
use App\Domain\Fleet\RegisterVehicle;
use App\Domain\Fleet\VehicleData;
use App\Entity\User;
use App\Form\VehicleType;
use App\Security\Voter\DriverVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED')]
#[Route('/vehicules')]
final class VehicleController extends AbstractController
{
    /**
     * US-03 : enregistrer un véhicule ; le premier fait du compte un conducteur.
     */
    #[Route('/nouveau', name: 'app_vehicle_new', methods: ['GET', 'POST'])]
    public function new(Request $request, RegisterVehicle $registerVehicle, #[CurrentUser] User $user): Response
    {
        $data = new VehicleData();
        $form = $this->createForm(VehicleType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $wasDriver = $this->isGranted(DriverVoter::IS_DRIVER);

            try {
                $registerVehicle($user, $data);

                $this->addFlash('success', $wasDriver
                    ? 'Véhicule enregistré.'
                    : 'Véhicule enregistré : vous êtes maintenant conducteur.');

                return $this->redirectToRoute('app_home');
            } catch (PlateAlreadyRegistered) {
                $form->get('plate')->addError(new FormError('Cette immatriculation est déjà enregistrée.'));
            }
        }

        return $this->render('vehicle/new.html.twig', ['form' => $form]);
    }
}
