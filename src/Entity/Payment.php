<?php

namespace App\Entity;

use App\Domain\Payment\PaymentType;
use App\Repository\PaymentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Paiement simulé accepté (US-17) : débit à la réservation, remboursement à l'annulation.
 *
 * Un paiement refusé n'est pas enregistré : la réservation n'existe pas non plus. Aucune donnée de carte n'est
 * conservée en dehors des 4 derniers chiffres. La base vérifie amount_cents > 0 (CHECK chk_payment_amount).
 */
#[ORM\Entity(repositoryClass: PaymentRepository::class)]
#[ORM\Index(name: 'idx_payment_booking_type', columns: ['booking_id', 'type'])]
class Payment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'payments')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Booking $booking;

    #[ORM\Column(length: 20, enumType: PaymentType::class)]
    private PaymentType $type;

    #[ORM\Column]
    private int $amountCents;

    /** Référence de la transaction chez le prestataire (simulé : « SIM-… »). */
    #[ORM\Column(length: 60)]
    private string $providerRef;

    /** 4 derniers chiffres de la carte ; inconnus pour les réservations antérieures à US-17. */
    #[ORM\Column(type: Types::STRING, length: 4, nullable: true, options: ['fixed' => true])]
    private ?string $cardLast4;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    private function __construct(Booking $booking, PaymentType $type, int $amountCents, string $providerRef, ?string $cardLast4, \DateTimeImmutable $createdAt)
    {
        $this->booking = $booking;
        $this->type = $type;
        $this->amountCents = $amountCents;
        $this->providerRef = $providerRef;
        $this->cardLast4 = $cardLast4;
        $this->createdAt = $createdAt;
    }

    public static function charge(Booking $booking, int $amountCents, string $providerRef, string $cardLast4, \DateTimeImmutable $at): self
    {
        $payment = new self($booking, PaymentType::Charge, $amountCents, $providerRef, $cardLast4, $at);
        $booking->addPayment($payment);

        return $payment;
    }

    /** Le remboursement revient sur la carte du débit. */
    public static function refund(self $charge, int $amountCents, string $providerRef, \DateTimeImmutable $at): self
    {
        $payment = new self($charge->booking, PaymentType::Refund, $amountCents, $providerRef, $charge->cardLast4, $at);
        $charge->booking->addPayment($payment);

        return $payment;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBooking(): Booking
    {
        return $this->booking;
    }

    public function getType(): PaymentType
    {
        return $this->type;
    }

    public function getAmountCents(): int
    {
        return $this->amountCents;
    }

    public function getProviderRef(): string
    {
        return $this->providerRef;
    }

    public function getCardLast4(): ?string
    {
        return $this->cardLast4;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
