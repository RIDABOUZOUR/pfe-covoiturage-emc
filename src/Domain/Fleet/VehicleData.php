<?php

namespace App\Domain\Fleet;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Données saisies pour enregistrer un véhicule (US-03, règles de création d'US-07).
 */
final class VehicleData
{
    #[Assert\NotBlank(message: 'Veuillez saisir la marque.')]
    #[Assert\Length(max: 60, maxMessage: 'La marque ne doit pas dépasser {{ limit }} caractères.')]
    public ?string $brand = null;

    #[Assert\NotBlank(message: 'Veuillez saisir le modèle.')]
    #[Assert\Length(max: 60, maxMessage: 'Le modèle ne doit pas dépasser {{ limit }} caractères.')]
    public ?string $model = null;

    #[Assert\NotBlank(message: 'Veuillez saisir la couleur.')]
    #[Assert\Length(max: 30, maxMessage: 'La couleur ne doit pas dépasser {{ limit }} caractères.')]
    public ?string $color = null;

    #[Assert\NotBlank(message: 'Veuillez saisir l\'immatriculation.')]
    public ?string $plate = null;

    #[Assert\NotNull(message: 'Veuillez indiquer le nombre de places passagers.')]
    #[Assert\Range(notInRangeMessage: 'Un véhicule offre de {{ min }} à {{ max }} places passagers.', min: 1, max: 8)]
    public ?int $seats = null;

    #[Assert\Callback]
    public function validatePlate(ExecutionContextInterface $context): void
    {
        if (null === $this->plate || '' === trim($this->plate) || Plate::isValid($this->plate)) {
            return;
        }

        $context->buildViolation('Saisissez une immatriculation valide, par exemple 12345-A-6.')
            ->atPath('plate')
            ->addViolation();
    }
}
