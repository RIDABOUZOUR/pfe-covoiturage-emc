<?php

namespace App\Entity;

use App\Repository\VehicleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Véhicule d'un conducteur. Posséder au moins un véhicule fait d'un compte un conducteur (US-03).
 *
 * La base garantit aussi 1 <= seats <= 8 (CHECK chk_vehicle_seats, ajouté dans la migration).
 */
#[ORM\Entity(repositoryClass: VehicleRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_vehicle_plate', columns: ['plate'])]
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
    private string $brand;

    #[ORM\Column(length: 60)]
    private string $model;

    #[ORM\Column(length: 30)]
    private string $color;

    /** Normalisée par Plate::normalize(), par exemple 12345-A-6. */
    #[ORM\Column(length: 20)]
    private string $plate;

    /** Places passagers, de 1 à 8. */
    #[ORM\Column(type: Types::SMALLINT)]
    private int $seats;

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
}
