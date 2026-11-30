<?php

namespace App\Entity;

use App\Domain\Geography\Region;
use App\Domain\Geography\UniqueCityName;
use App\Repository\CityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Ville desservie, choisie comme étape d'un trajet (US-05).
 *
 * Le nom est unique à la casse et aux accents près : c'est le slug qui porte l'unicité.
 * Les coordonnées sont limitées à la zone couverte par la plateforme (voir docs/DECISIONS.md).
 */
#[ORM\Entity(repositoryClass: CityRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_city_slug', columns: ['slug'])]
#[UniqueCityName]
class City
{
    public const MIN_LATITUDE = 20.5;
    public const MAX_LATITUDE = 36.0;
    public const MIN_LONGITUDE = -17.5;
    public const MAX_LONGITUDE = -0.9;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Veuillez saisir le nom de la ville.')]
    #[Assert\Length(max: 100, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.')]
    private string $name = '';

    /** Calculé à partir du nom par SaveCity, par exemple « beni-mellal ». */
    #[ORM\Column(length: 120)]
    private string $slug = '';

    #[ORM\Column(length: 80, enumType: Region::class)]
    #[Assert\NotNull(message: 'Veuillez choisir la région.')]
    private ?Region $region = null;

    /** Degrés décimaux ; Doctrine représente un DECIMAL par une chaîne. */
    #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 6)]
    #[Assert\NotBlank(message: 'Veuillez saisir la latitude.')]
    #[Assert\Range(
        notInRangeMessage: 'La latitude doit être comprise entre {{ min }} et {{ max }} (vérifiez que latitude et longitude ne sont pas inversées).',
        min: self::MIN_LATITUDE,
        max: self::MAX_LATITUDE,
    )]
    private ?string $latitude = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 9, scale: 6)]
    #[Assert\NotBlank(message: 'Veuillez saisir la longitude.')]
    #[Assert\Range(
        notInRangeMessage: 'La longitude doit être comprise entre {{ min }} et {{ max }} (vérifiez que latitude et longitude ne sont pas inversées).',
        min: self::MIN_LONGITUDE,
        max: self::MAX_LONGITUDE,
    )]
    private ?string $longitude = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): void
    {
        $this->slug = $slug;
    }

    public function getRegion(): ?Region
    {
        return $this->region;
    }

    public function setRegion(?Region $region): void
    {
        $this->region = $region;
    }

    public function getLatitude(): ?string
    {
        return $this->latitude;
    }

    public function setLatitude(?string $latitude): void
    {
        $this->latitude = $latitude;
    }

    public function getLongitude(): ?string
    {
        return $this->longitude;
    }

    public function setLongitude(?string $longitude): void
    {
        $this->longitude = $longitude;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
