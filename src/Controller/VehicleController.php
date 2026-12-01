<?php

namespace App\Controller;

use App\Domain\Fleet\PlateAlreadyRegistered;
use App\Domain\Fleet\RegisterVehicle;
use App\Domain\Fleet\SeatsBelowUpcomingOffer;
use App\Domain\Fleet\UpdateVehicle;
use App\Domain\Fleet\VehicleData;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Form\VehicleType;
use App\Repository\VehicleRepository;
use App\Security\Voter\DriverVoter;
use App\Security\Voter\VehicleVoter;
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
     * US-07 : je ne vois que mes propres véhicules.
     */
    #[Route('', name: 'app_vehicle_index', methods: ['GET'])]
    public function index(VehicleRepository $vehicles, #[CurrentUser] User $user): Response
    {
        return $this->render('vehicle/index.html.twig', ['vehicles' => $vehicles->findByOwner($user)]);
    }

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

                return $this->redirectToRoute('app_vehicle_index');
            } catch (PlateAlreadyRegistered) {
                $form->get('plate')->addError(new FormError('Cette immatriculation est déjà enregistrée.'));
            }
        }

        return $this->render('vehicle/new.html.twig', ['form' => $form]);
    }

    /**
     * US-07 : je ne modifie que mes propres véhicules (403 sinon).
     */
    #[Route('/{id}/modifier', name: 'app_vehicle_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(VehicleVoter::EDIT, 'vehicle')]
    public function edit(Vehicle $vehicle, Request $request, UpdateVehicle $updateVehicle): Response
    {
        $data = VehicleData::fromVehicle($vehicle);
        $form = $this->createForm(VehicleType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $updateVehicle($vehicle, $data);
                $this->addFlash('success', 'Véhicule modifié.');

                return $this->redirectToRoute('app_vehicle_index');
            } catch (PlateAlreadyRegistered) {
                $form->get('plate')->addError(new FormError('Cette immatriculation est déjà enregistrée.'));
            } catch (SeatsBelowUpcomingOffer $e) {
                $form->get('seats')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('vehicle/edit.html.twig', ['form' => $form, 'vehicle' => $vehicle]);
    }
}
