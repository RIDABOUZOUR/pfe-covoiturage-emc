<?php

namespace App\Domain\Trip;

use App\Entity\City;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Une étape saisie à la publication : la ville, son horaire et, sauf pour le départ,
 * le prix par place du tronçon qui y mène depuis l'étape précédente.
 */
final class StopData
{
    #[Assert\NotNull(message: 'Choisissez une ville.')]
    public ?City $city = null;

    #[Assert\NotNull(message: 'Indiquez l\'horaire de cette étape.')]
    public ?\DateTimeImmutable $at = null;

    /** En centimes de dirham ; ignoré pour la première étape. */
    public ?int $priceCents = null;

    public static function of(City $city, \DateTimeImmutable $at, ?int $priceCents = null): self
    {
        $stop = new self();
        $stop->city = $city;
        $stop->at = $at;
        $stop->priceCents = $priceCents;

        return $stop;
    }
}
