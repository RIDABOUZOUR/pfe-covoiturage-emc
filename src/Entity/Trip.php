<?php

namespace App\Entity;

use App\Domain\Trip\TripStatus;
use App\Repository\TripRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Trajet publié par un conducteur (US-08) : des étapes ordonnées (TripStop, positions 0..n)
 * et un tronçon (TripSegment) entre chaque paire d'étapes consécutives.
 *
 * Construit par App\Domain\Trip\PublishTrip, qui applique les règles de publication.
 * Toutes les dates sont en UTC.
 */
#[ORM\Entity(repositoryClass: TripRepository::class)]
#[ORM\Index(name: 'idx_trip_status_departure', columns: ['status', 'departure_at'])]
class Trip
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $driver;

    /** Clé étrangère sans suppression en cascade : un véhicule qui a servi est archivé, jamais effacé. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Vehicle $vehicle;

    #[ORM\Column(length: 20, enumType: TripStatus::class)]
    private TripStatus $status = TripStatus::Published;

    /** Places proposées aux passagers ; c'est la capacité de chaque tronçon. */
    #[ORM\Column(type: Types::SMALLINT)]
    private int $totalSeats;

    /** Copie de l'horaire de la première étape, pour trier et filtrer sans jointure. */
    #[ORM\Column]
    private \DateTimeImmutable $departureAt;

    /** US-28 (OSRM) : distance, durée et tracé de l'itinéraire, sommes des tronçons ; null si inconnus. */
    #[ORM\Column(nullable: true)]
    private ?int $distanceM = null;

    #[ORM\Column(nullable: true)]
    private ?int $durationS = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $routeGeometry = null;

    /** US-30 : vrai si un tronçon au moins est estimé à vol d'oiseau × 1,3 (OSRM en panne). */
    #[ORM\Column(options: ['default' => false])]
    private bool $distanceEstimated = false;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** US-12 : date de l'annulation par le conducteur. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    /** US-12 : motif facultatif, transmis aux passagers. */
    #[ORM\Column(length: 300, nullable: true)]
    private ?string $cancellationReason = null;

    /** @var Collection<int, TripStop> */
    #[ORM\OneToMany(targetEntity: TripStop::class, mappedBy: 'trip', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $stops;

    /** @var Collection<int, TripSegment> */
    #[ORM\OneToMany(targetEntity: TripSegment::class, mappedBy: 'trip', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $segments;

    public function __construct(User $driver, Vehicle $vehicle, int $totalSeats, \DateTimeImmutable $createdAt)
    {
        $this->driver = $driver;
        $this->vehicle = $vehicle;
        $this->totalSeats = $totalSeats;
        $this->createdAt = $createdAt->setTimezone(new \DateTimeZone('UTC'));
        $this->departureAt = $this->createdAt;
        $this->stops = new ArrayCollection();
        $this->segments = new ArrayCollection();
    }

    /**
     * Ajoute l'étape suivante et, à partir de la deuxième, le tronçon qui y mène.
     *
     * @param int|null $priceCents prix par place du tronçon depuis l'étape précédente (null pour la première étape)
     */
    public function addStop(City $city, \DateTimeImmutable $at, ?int $priceCents = null): TripStop
    {
        $position = $this->stops->count();
        $stop = new TripStop($this, $city, $position, $at);
        $this->stops->add($stop);

        if (0 === $position) {
            $this->departureAt = $stop->getDepartureAt();

            return $stop;
        }

        $previous = $this->stops->get($position - 1);
        \assert($previous instanceof TripStop);
        $this->segments->add(new TripSegment($this, $previous, $stop, $position - 1, (int) $priceCents, $this->totalSeats));

        return $stop;
    }

    /**
     * US-11 : vide l'itinéraire avant de le reconstruire avec addStop(). Seulement sans réservation.
     * Les étapes et tronçons retirés sont supprimés en base (orphanRemoval).
     */
    public function replaceItinerary(Vehicle $vehicle, int $totalSeats): void
    {
        \assert(!$this->hasBookings(), 'Un trajet réservé garde ses étapes.');
        $this->vehicle = $vehicle;
        $this->totalSeats = $totalSeats;
        $this->segments->clear();
        $this->stops->clear();
    }

    /**
     * US-11 : décale les étapes, dans l'ordre des positions. Les horaires annoncés ne changent pas.
     *
     * @param list<\DateTimeImmutable> $times
     */
    public function reschedule(array $times): void
    {
        $stops = $this->getStops();
        \assert(\count($times) === \count($stops));
        foreach ($stops as $i => $stop) {
            $stop->reschedule($times[$i]);
        }
        $this->departureAt = $this->getOrigin()->getDepartureAt();
    }

    /**
     * US-12 : date et motif de l'annulation. Le statut, lui, passe par la transition « cancel » du workflow.
     */
    public function recordCancellation(\DateTimeImmutable $at, ?string $reason): void
    {
        $this->cancelledAt = $at->setTimezone(new \DateTimeZone('UTC'));
        $this->cancellationReason = $reason;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function getCancellationReason(): ?string
    {
        return $this->cancellationReason;
    }

    /** « Réservé » : au moins une place vendue sur un tronçon. */
    public function hasBookings(): bool
    {
        foreach ($this->segments as $segment) {
            if ($segment->getSeatsBooked() > 0) {
                return true;
            }
        }

        return false;
    }

    /** US-11 : publié et pas encore parti. */
    public function isEditableAt(\DateTimeImmutable $now): bool
    {
        return TripStatus::Published === $this->status && $this->departureAt > $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDriver(): User
    {
        return $this->driver;
    }

    public function getVehicle(): Vehicle
    {
        return $this->vehicle;
    }

    public function getStatus(): TripStatus
    {
        return $this->status;
    }

    /** Réservé au workflow « trip ». */
    public function setStatus(TripStatus $status): void
    {
        $this->status = $status;
    }

    public function getTotalSeats(): int
    {
        return $this->totalSeats;
    }

    public function getDepartureAt(): \DateTimeImmutable
    {
        return $this->departureAt;
    }

    public function getArrivalAt(): \DateTimeImmutable
    {
        return $this->getDestination()->getArrivalAt();
    }

    public function getDistanceM(): ?int
    {
        return $this->distanceM;
    }

    public function getDurationS(): ?int
    {
        return $this->durationS;
    }

    public function getRouteGeometry(): ?string
    {
        return $this->routeGeometry;
    }

    /**
     * US-28 : distance et durée par la route, et tracé en JSON ([[longitude, latitude], …]).
     * Écrit par TripRouteCalculator ; null efface un itinéraire qui ne correspond plus aux étapes.
     * US-30 : $estimated si la distance est (en partie) estimée à vol d'oiseau ; ni durée ni tracé alors.
     */
    public function setRoute(?int $distanceM, ?int $durationS, ?string $geometry, bool $estimated = false): void
    {
        $this->distanceM = $distanceM;
        $this->durationS = $durationS;
        $this->routeGeometry = $geometry;
        $this->distanceEstimated = $estimated;
    }

    public function isDistanceEstimated(): bool
    {
        return $this->distanceEstimated;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @return list<TripStop>
     */
    public function getStops(): array
    {
        return array_values($this->stops->toArray());
    }

    /**
     * @return list<TripSegment>
     */
    public function getSegments(): array
    {
        return array_values($this->segments->toArray());
    }

    public function getOrigin(): TripStop
    {
        $stop = $this->stops->first();
        \assert($stop instanceof TripStop, 'Un trajet a au moins deux étapes.');

        return $stop;
    }

    public function getDestination(): TripStop
    {
        $stop = $this->stops->last();
        \assert($stop instanceof TripStop, 'Un trajet a au moins deux étapes.');

        return $stop;
    }

    /** Par exemple « Agadir → Essaouira → Casablanca ». */
    public function getItinerary(): string
    {
        return implode(' → ', array_map(static fn (TripStop $stop): string => $stop->getCity()->getName(), $this->getStops()));
    }

    public function __toString(): string
    {
        return \sprintf('%s → %s, %s', $this->getOrigin()->getCity()->getName(), $this->getDestination()->getCity()->getName(), $this->departureAt->format('d/m/Y H:i'));
    }
}
