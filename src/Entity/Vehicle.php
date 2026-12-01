<?php

namespace App\Entity;

use App\Domain\Fleet\Plate;
use App\Domain\Fleet\UniquePlate;
use App\Repository\VehicleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Véhicule d'un conducteur. Posséder au moins un véhicule fait d'un compte un conducteur (US-03).
 *
 * La base garantit aussi 1 <= seats <= 8 (CHECK chk_vehicle_seats, ajouté dans la migration).
 * Les contraintes ci-dessous valident les corrections du back-office (US-06) ; la création valide VehicleData.
 */
#[ORM\Entity(repositoryClass: VehicleRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_vehicle_plate', columns: ['plate'])]
#[UniquePlate]
class Vehicle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $owner;

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank(message: 'Veuillez saisir la marque.')]
    #[Assert\Length(max: 60, maxMessage: 'La marque ne doit pas dépasser {{ limit }} caractères.')]
    private string $brand;

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank(message: 'Veuillez saisir le modèle.')]
    #[Assert\Length(max: 60, maxMessage: 'Le modèle ne doit pas dépasser {{ limit }} caractères.')]
    private string $model;

    #[ORM\Column(length: 30)]
    #[Assert\NotBlank(message: 'Veuillez saisir la couleur.')]
    #[Assert\Length(max: 30, maxMessage: 'La couleur ne doit pas dépasser {{ limit }} caractères.')]
    private string $color;

    /** Normalisée par Plate::normalize(), par exemple 12345-A-6. */
    #[ORM\Column(length: 20)]
    #[Assert\NotBlank(message: 'Veuillez saisir l\'immatriculation.')]
    private string $plate;

    /** Places passagers, de 1 à 8. */
    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\Range(notInRangeMessage: 'Un véhicule offre de {{ min }} à {{ max }} places passagers.', min: 1, max: 8)]
    private int $seats;

    /**
     * Un véhicule qui a servi à des trajets passés n'est jamais effacé : il est archivé (US-07, US-08).
     * Il disparaît alors de « Mes véhicules » et des choix de publication, mais reste lié à l'historique.
     */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $archivedAt = null;

    public function __construct(User $owner, string $brand, string $model, string $color, string $plate, int $seats)
    {
        $this->owner = $owner;
        $this->brand = $brand;
        $this->model = $model;
        $this->color = $color;
        $this->plate = $plate;
        $this->seats = $seats;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getBrand(): string
    {
        return $this->brand;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    public function getPlate(): string
    {
        return $this->plate;
    }

    public function getSeats(): int
    {
        return $this->seats;
    }

    public function getArchivedAt(): ?\DateTimeImmutable
    {
        return $this->archivedAt;
    }

    public function isArchived(): bool
    {
        return null !== $this->archivedAt;
    }

    public function archive(\DateTimeImmutable $at): void
    {
        $this->archivedAt = $at->setTimezone(new \DateTimeZone('UTC'));
    }

    // Corrections par l'administrateur (US-06). Le propriétaire n'est jamais modifiable.
    // Un champ vidé arrive à null : il devient une valeur vide, refusée par la validation.

    public function setBrand(?string $brand): void
    {
        $this->brand = $brand ?? '';
    }

    public function setModel(?string $model): void
    {
        $this->model = $model ?? '';
    }

    public function setColor(?string $color): void
    {
        $this->color = $color ?? '';
    }

    /** CorrectVehicle normalise ensuite la valeur. */
    public function setPlate(?string $plate): void
    {
        $this->plate = $plate ?? '';
    }

    public function setSeats(?int $seats): void
    {
        $this->seats = $seats ?? 0;
    }

    #[Assert\Callback]
    public function validatePlate(ExecutionContextInterface $context): void
    {
        if ('' === trim($this->plate) || Plate::isValid($this->plate)) {
            return;
        }

        $context->buildViolation('Saisissez une immatriculation valide, par exemple 12345-A-6.')
            ->atPath('plate')
            ->addViolation();
    }

    public function __toString(): string
    {
        return \sprintf('%s %s (%s)', $this->brand, $this->model, $this->plate);
    }
}
