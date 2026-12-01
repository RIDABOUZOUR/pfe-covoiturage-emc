<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Étape d'un trajet. Position 0 = départ, dernière position = arrivée.
 *
 * Un seul horaire est saisi par étape (US-08) : arrivée et départ y sont égaux. Les deux colonnes restent
 * séparées, comme dans le modèle de données, pour permettre plus tard une pause à une étape.
 * La base garantit qu'une ville ne figure qu'une fois par trajet, et qu'une ville utilisée ne peut pas
 * être supprimée (clé étrangère RESTRICT, US-05).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_trip_stop_position', columns: ['trip_id', 'position'])]
#[ORM\UniqueConstraint(name: 'uniq_trip_stop_city', columns: ['trip_id', 'city_id'])]
#[ORM\Index(name: 'idx_trip_stop_city_departure', columns: ['city_id', 'departure_at'])]
class TripStop
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'stops')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Trip $trip;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private City $city;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position;

    #[ORM\Column]
    private \DateTimeImmutable $arrivalAt;

    #[ORM\Column]
    private \DateTimeImmutable $departureAt;

    /**
     * US-11 : horaire annoncé, référence de la limite de 30 minutes une fois le trajet réservé.
     * Il suit les modifications tant qu'il n'y a pas de réservation (l'itinéraire est alors reconstruit),
     * puis reste figé : reschedule() ne le touche pas.
     */
    #[ORM\Column]
    private \DateTimeImmutable $plannedAt;

    public function __construct(Trip $trip, City $city, int $position, \DateTimeImmutable $at)
    {
        $at = $at->setTimezone(new \DateTimeZone('UTC'));
        $this->trip = $trip;
        $this->city = $city;
        $this->position = $position;
        $this->arrivalAt = $at;
        $this->departureAt = $at;
        $this->plannedAt = $at;
    }

    /** US-11 : décale l'étape sans changer l'horaire annoncé. */
    public function reschedule(\DateTimeImmutable $at): void
    {
        $at = $at->setTimezone(new \DateTimeZone('UTC'));
        $this->arrivalAt = $at;
        $this->departureAt = $at;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTrip(): Trip
    {
        return $this->trip;
    }

    public function getCity(): City
    {
        return $this->city;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getArrivalAt(): \DateTimeImmutable
    {
        return $this->arrivalAt;
    }

    public function getDepartureAt(): \DateTimeImmutable
    {
        return $this->departureAt;
    }

    public function getPlannedAt(): \DateTimeImmutable
    {
        return $this->plannedAt;
    }
}
