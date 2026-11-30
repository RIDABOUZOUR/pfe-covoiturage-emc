<?php

namespace App\Controller;

use App\Domain\Account\EmailAlreadyUsed;
use App\Domain\Account\RegisterUser;
use App\Domain\Account\RegistrationData;
use App\Form\RegistrationType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    /**
     * US-01 : création de compte, puis connexion automatique et retour à l'accueil.
     */
    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, RegisterUser $registerUser, Security $security): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        $data = new RegistrationData();
        $form = $this->createForm(RegistrationType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $user = $registerUser($data);
                $security->login($user, 'form_login', 'main');

                return $this->redirectToRoute('app_home');
            } catch (EmailAlreadyUsed) {
                $form->get('email')->addError(new FormError('Un compte existe déjà avec cet email.'));
            }
        }

        // render() répond 422 si le formulaire est soumis et invalide (attendu par Turbo).
        return $this->render('registration/register.html.twig', ['form' => $form]);
    }
}
