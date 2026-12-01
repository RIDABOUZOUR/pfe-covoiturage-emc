<?php

namespace App\Entity;

use App\Domain\Review\ReviewDirection;
use App\Repository\ReviewRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Avis laissé après un trajet effectué (US-24, US-25) : une note de 1 à 5 et un commentaire facultatif.
 *
 * Un avis par réservation et par sens (clé unique uniq_review_booking_direction), donc 0 à 2 par réservation.
 * La base vérifie aussi la note (chk_review_rating) et qu'on ne se note pas soi-même (chk_review_author_target).
 * Un avis est définitif.
 */
#[ORM\Entity(repositoryClass: ReviewRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_review_booking_direction', columns: ['booking_id', 'direction'])]
#[ORM\Index(name: 'idx_review_target_direction', columns: ['target_id', 'direction', 'created_at'])]
class Review
{
    public const MAX_COMMENT_LENGTH = 1000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Booking $booking;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $author;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $target;

    #[ORM\Column(length: 20, enumType: ReviewDirection::class)]
    private ReviewDirection $direction;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $rating;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $comment;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Booking $booking, ReviewDirection $direction, int $rating, ?string $comment, \DateTimeImmutable $createdAt)
    {
        $driver = $booking->getTrip()->getDriver();
        $passenger = $booking->getPassenger();
        $this->booking = $booking;
        $this->direction = $direction;
        $this->author = ReviewDirection::PassengerToDriver === $direction ? $passenger : $driver;
        $this->target = ReviewDirection::PassengerToDriver === $direction ? $driver : $passenger;
        $this->rating = $rating;
        $this->comment = $comment;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBooking(): Booking
    {
        return $this->booking;
    }

    public function getAuthor(): User
    {
        return $this->author;
    }

    public function getTarget(): User
    {
        return $this->target;
    }

    public function getDirection(): ReviewDirection
    {
        return $this->direction;
    }

    public function getRating(): int
    {
        return $this->rating;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function __toString(): string
    {
        return \sprintf('%d/5 de %s pour %s', $this->rating, $this->author->getPublicName(), $this->target->getPublicName());
    }
}
