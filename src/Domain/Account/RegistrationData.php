<?php

namespace App\Domain\Account;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Données saisies à l'inscription (US-01), validées avant d'être passées à RegisterUser.
 */
final class RegistrationData
{
    #[Assert\NotBlank(message: 'Veuillez saisir votre email.')]
    #[Assert\Email(message: 'Cet email n\'est pas valide.')]
    #[Assert\Length(max: 180, maxMessage: 'L\'email ne doit pas dépasser {{ limit }} caractères.')]
    public ?string $email = null;

    #[Assert\NotBlank(message: 'Veuillez choisir un mot de passe.')]
    #[Assert\Length(
        min: 8,
        max: 4096,
        minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.',
        maxMessage: 'Le mot de passe ne doit pas dépasser {{ limit }} caractères.',
    )]
    public ?string $plainPassword = null;

    #[Assert\NotBlank(message: 'Veuillez saisir votre prénom.')]
    #[Assert\Length(max: 100, maxMessage: 'Le prénom ne doit pas dépasser {{ limit }} caractères.')]
    public ?string $firstName = null;

    #[Assert\NotBlank(message: 'Veuillez saisir votre nom.')]
    #[Assert\Length(max: 100, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.')]
    public ?string $lastName = null;

    #[Assert\NotBlank(message: 'Veuillez saisir votre téléphone.')]
    public ?string $phone = null;

    #[Assert\Callback]
    public function validatePhone(ExecutionContextInterface $context): void
    {
        if (null === $this->phone || '' === $this->phone || MoroccanPhone::isValid($this->phone)) {
            return;
        }

        $context->buildViolation('Saisissez un numéro de mobile marocain, par exemple 06 12 34 56 78.')
            ->atPath('phone')
            ->addViolation();
    }
}
