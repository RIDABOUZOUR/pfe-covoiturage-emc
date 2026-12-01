<?php

namespace App\Domain\Trip;

use App\Entity\Trip;
use App\Entity\Vehicle;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Trajet saisi par le conducteur (US-08). Les règles qui portent sur l'ensemble sont dans ValidTripPlan.
 */
#[ValidTripPlan]
final class TripData
{
    public const MIN_STOPS = 2;
    public const MAX_STOPS = 8;
    /** 2 000 DH par place et par tronçon : au-delà, c'est presque sûrement une faute de frappe (US-09). */
    public const MAX_SEGMENT_PRICE_CENTS = 200_000;

    #[Assert\NotNull(message: 'Choisissez le véhicule.')]
    public ?Vehicle $vehicle = null;

    #[Assert\NotNull(message: 'Indiquez le nombre de places proposées.')]
    #[Assert\Range(notInRangeMessage: 'Proposez de {{ min }} à {{ max }} places.', min: 1, max: 8)]
    public ?int $seats = null;

    /** @var array<int, StopData> clés quelconques : le formulaire peut retirer une étape au milieu */
    #[Assert\Count(
        min: self::MIN_STOPS,
        max: self::MAX_STOPS,
        minMessage: 'Un trajet a au moins {{ limit }} étapes : le départ et l\'arrivée.',
        maxMessage: 'Un trajet a au plus {{ limit }} étapes.',
    )]
    #[Assert\Valid]
    public array $stops = [];

    /**
     * Formulaire neuf : un départ et une arrivée à remplir.
     */
    public static function blank(): self
    {
        $data = new self();
        $data->stops = [new StopData(), new StopData()];

        return $data;
    }

    /**
     * US-11 : formulaire de modification pré-rempli avec le trajet tel qu'il est.
     */
    public static function fromTrip(Trip $trip): self
    {
        $data = new self();
        $data->vehicle = $trip->getVehicle();
        $data->seats = $trip->getTotalSeats();
        $segments = $trip->getSegments();
        foreach ($trip->getStops() as $i => $stop) {
            $data->stops[] = StopData::of($stop->getCity(), $stop->getDepartureAt(), 0 === $i ? null : $segments[$i - 1]->getPriceCents());
        }

        return $data;
    }
}
