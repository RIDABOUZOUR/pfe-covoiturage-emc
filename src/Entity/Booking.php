<?php

namespace App\Entity;

use App\Domain\Booking\BookingStatus;
use App\Domain\Payment\PaymentType;
use App\Repository\BookingRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Réservation d'une portion de trajet (US-15), de l'étape fromPosition à l'étape toPosition.
 *
 * Elle occupe seats places sur les tronçons fromPosition..toPosition-1. Le prix est figé à la création :
 * un changement ultérieur du prix d'un tronçon ne le modifie pas. La base vérifie 1 <= seats <= 4 et
 * fromPosition < toPosition (CHECK chk_booking_seats, chk_booking_portion).
 */
#[ORM\Entity(repositoryClass: BookingRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_booking_reference', columns: ['reference'])]
#[ORM\UniqueConstraint(name: 'uniq_booking_idempotency_key', columns: ['idempotency_key'])]
#[ORM\Index(name: 'idx_booking_trip_status', columns: ['trip_id', 'status'])]
class Booking
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(length: 12)]
    private string $reference;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Trip $trip;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $passenger;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private TripStop $fromStop;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private TripStop $toStop;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $fromPosition;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $toPosition;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $seats;

    /** Prix payé pour toutes les places, en centimes, figé à la réservation. */
    #[ORM\Column]
    private int $totalPriceCents;

    #[ORM\Column(length: 30, enumType: BookingStatus::class)]
    private BookingStatus $status = BookingStatus::Confirmed;

    /** US-19 : un même formulaire envoyé deux fois ne crée qu'une réservation. */
    #[ORM\Column(type: Types::GUID)]
    private string $idempotencyKey;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    /** Montant remboursé, en centimes, fixé à l'annulation. */
    #[ORM\Column(nullable: true)]
    private ?int $refundCents = null;

    /** @var Collection<int, Payment> US-17 : débit, puis remboursement éventuel. */
    #[ORM\OneToMany(targetEntity: Payment::class, mappedBy: 'booking', cascade: ['persist'])]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $payments;

    public function __construct(
        string $reference,
        Trip $trip,
        User $passenger,
        TripStop $fromStop,
        TripStop $toStop,
        int $seats,
        int $totalPriceCents,
        string $idempotencyKey,
        \DateTimeImmutable $createdAt,
    ) {
        $this->reference = $reference;
        $this->trip = $trip;
        $this->passenger = $passenger;
        $this->fromStop = $fromStop;
        $this->toStop = $toStop;
        $this->fromPosition = $fromStop->getPosition();
        $this->toPosition = $toStop->getPosition();
        $this->seats = $seats;
        $this->totalPriceCents = $totalPriceCents;
        $this->idempotencyKey = $idempotencyKey;
        $this->createdAt = $createdAt;
        $this->payments = new ArrayCollection();
    }

    /** Appelé par Payment::charge() et Payment::refund(). */
    public function addPayment(Payment $payment): void
    {
        $this->payments->add($payment);
    }

    /** @return list<Payment> */
    public function getPayments(): array
    {
        return array_values($this->payments->toArray());
    }

    /** US-17 : le débit fait à la réservation. */
    public function getCharge(): ?Payment
    {
        foreach ($this->payments as $payment) {
            if (PaymentType::Charge === $payment->getType()) {
                return $payment;
            }
        }

        return null;
    }

    public function getRefund(): ?Payment
    {
        foreach ($this->payments as $payment) {
            if (PaymentType::Refund === $payment->getType()) {
                return $payment;
            }
        }

        return null;
    }

    /** Annulation : le statut passe par le workflow « booking », ceci n'enregistre que la date et le remboursement. */
    public function recordCancellation(\DateTimeImmutable $at, int $refundCents): void
    {
        $this->cancelledAt = $at;
        $this->refundCents = $refundCents;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getTrip(): Trip
    {
        return $this->trip;
    }

    public function getPassenger(): User
    {
        return $this->passenger;
    }

    public function getFromStop(): TripStop
    {
        return $this->fromStop;
    }

    public function getToStop(): TripStop
    {
        return $this->toStop;
    }

    public function getFromPosition(): int
    {
        return $this->fromPosition;
    }

    public function getToPosition(): int
    {
        return $this->toPosition;
    }

    public function getSeats(): int
    {
        return $this->seats;
    }

    public function getTotalPriceCents(): int
    {
        return $this->totalPriceCents;
    }

    public function getStatus(): BookingStatus
    {
        return $this->status;
    }

    /** Réservé au workflow « booking » (marking store « method »). */
    public function setStatus(BookingStatus $status): void
    {
        $this->status = $status;
    }

    public function getIdempotencyKey(): string
    {
        return $this->idempotencyKey;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function getRefundCents(): ?int
    {
        return $this->refundCents;
    }

    public function getPortion(): string
    {
        return $this->fromStop->getCity()->getName().' → '.$this->toStop->getCity()->getName();
    }

    public function __toString(): string
    {
        return $this->reference;
    }
}
