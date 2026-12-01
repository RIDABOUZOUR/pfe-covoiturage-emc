<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Tronçon entre deux étapes consécutives. Position i = de l'étape i à l'étape i+1.
 *
 * capacity et seatsBooked garantissent qu'aucune place n'est vendue deux fois : la base vérifie
 * 0 <= seats_booked <= capacity (CHECK chk_segment_seats). Seuls les services de réservation et
 * d'annulation modifient seatsBooked, sous verrou.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_trip_segment_position', columns: ['trip_id', 'position'])]
class TripSegment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'segments')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Trip $trip;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private TripStop $fromStop;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private TripStop $toStop;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position;

    /** US-28 : distance par la route (OSRM), en mètres ; null si elle n'a pas pu être calculée. */
    #[ORM\Column(nullable: true)]
    private ?int $distanceM = null;

    /** US-30 : distance estimée à vol d'oiseau × 1,3, faute d'itinéraire routier. */
    #[ORM\Column(options: ['default' => false])]
    private bool $distanceEstimated = false;

    /** Prix par place, en centimes de dirham. */
    #[ORM\Column]
    private int $priceCents;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $capacity;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    private int $seatsBooked = 0;

    public function __construct(Trip $trip, TripStop $fromStop, TripStop $toStop, int $position, int $priceCents, int $capacity)
    {
        $this->trip = $trip;
        $this->fromStop = $fromStop;
        $this->toStop = $toStop;
        $this->position = $position;
        $this->priceCents = $priceCents;
        $this->capacity = $capacity;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTrip(): Trip
    {
        return $this->trip;
    }

    public function getFromStop(): TripStop
    {
        return $this->fromStop;
    }

    public function getToStop(): TripStop
    {
        return $this->toStop;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getDistanceM(): ?int
    {
        return $this->distanceM;
    }

    public function setDistanceM(?int $distanceM, bool $estimated = false): void
    {
        $this->distanceM = $distanceM;
        $this->distanceEstimated = null !== $distanceM && $estimated;
    }

    public function isDistanceEstimated(): bool
    {
        return $this->distanceEstimated;
    }

    public function getPriceCents(): int
    {
        return $this->priceCents;
    }

    public function getCapacity(): int
    {
        return $this->capacity;
    }

    public function getSeatsBooked(): int
    {
        return $this->seatsBooked;
    }

    public function getFreeSeats(): int
    {
        return $this->capacity - $this->seatsBooked;
    }

    /**
     * US-15 : occupe des places sur ce tronçon. Appelé sous verrou du trajet ; le CHECK chk_segment_seats
     * reste le dernier filet si une écriture contournait ce contrôle.
     */
    public function reserve(int $seats): void
    {
        if ($seats < 1 || $seats > $this->getFreeSeats()) {
            throw new \LogicException(\sprintf('Tronçon %d : %d place(s) demandée(s), %d libre(s).', $this->position, $seats, $this->getFreeSeats()));
        }
        $this->seatsBooked += $seats;
    }

    /**
     * US-22 : rend des places sur ce tronçon, après l'annulation d'une réservation par le passager.
     */
    public function release(int $seats): void
    {
        if ($seats < 1 || $seats > $this->seatsBooked) {
            throw new \LogicException(\sprintf('Tronçon %d : %d place(s) à rendre, %d occupée(s).', $this->position, $seats, $this->seatsBooked));
        }
        $this->seatsBooked -= $seats;
    }
}
