<?php

namespace App\Domain\Review;

use App\Entity\Review;
use Symfony\Component\Validator\Constraints as Assert;

/** US-24, US-25 : saisie d'un avis, une note de 1 à 5 et un commentaire facultatif. */
final class ReviewData
{
    #[Assert\NotNull(message: 'Choisissez une note de 1 à 5 étoiles.')]
    #[Assert\Range(notInRangeMessage: 'Choisissez une note de 1 à 5 étoiles.', min: 1, max: 5)]
    public ?int $rating = null;

    #[Assert\Length(max: Review::MAX_COMMENT_LENGTH, maxMessage: 'Le commentaire fait au plus {{ limit }} caractères.')]
    public ?string $comment = null;

    public function __construct(?int $rating = null, ?string $comment = null)
    {
        $this->rating = $rating;
        $this->comment = $comment;
    }
}
