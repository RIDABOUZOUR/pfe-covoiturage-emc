<?php

namespace App\Entity;

use App\Domain\Invoicing\InvoiceType;
use App\Repository\InvoiceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * US-32 : facture (débit) ou avoir (remboursement) remis au passager. Une seule par paiement (index unique).
 *
 * Le contenu affiché est un instantané pris à l'émission (`snapshot`) : un nom ou un prix modifié ensuite ne
 * change pas une facture émise. Le PDF est recalculé à la demande depuis cet instantané.
 */
#[ORM\Entity(repositoryClass: InvoiceRepository::class)]
class Invoice
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Par exemple FA-2026-000001. */
    #[ORM\Column(length: 20, unique: true)]
    private string $number;

    #[ORM\Column(length: 20, enumType: InvoiceType::class)]
    private InvoiceType $type;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'RESTRICT')]
    private Payment $payment;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $recipient;

    #[ORM\Column]
    private int $amountCents;

    #[ORM\Column]
    private \DateTimeImmutable $issuedAt;

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $snapshot;

    /**
     * @param array<string, mixed> $snapshot
     */
    public function __construct(string $number, InvoiceType $type, Payment $payment, \DateTimeImmutable $issuedAt, array $snapshot)
    {
        $this->number = $number;
        $this->type = $type;
        $this->payment = $payment;
        $this->recipient = $payment->getBooking()->getPassenger();
        $this->amountCents = $payment->getAmountCents();
        $this->issuedAt = $issuedAt;
        $this->snapshot = $snapshot;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getType(): InvoiceType
    {
        return $this->type;
    }

    public function getPayment(): Payment
    {
        return $this->payment;
    }

    public function getBooking(): Booking
    {
        return $this->payment->getBooking();
    }

    public function getRecipient(): User
    {
        return $this->recipient;
    }

    public function getAmountCents(): int
    {
        return $this->amountCents;
    }

    public function getIssuedAt(): \DateTimeImmutable
    {
        return $this->issuedAt;
    }

    /** @return array<string, mixed> */
    public function getSnapshot(): array
    {
        return $this->snapshot;
    }

    public function getFilename(): string
    {
        return $this->number.'.pdf';
    }

    public function __toString(): string
    {
        return $this->number;
    }
}
