<?php

namespace App\Domain\Review\Event;

use App\Entity\Review;

/** Un avis vient d'être publié (US-24, US-25). Déclenché après l'enregistrement ; les emails pourront s'y abonner. */
final readonly class ReviewSubmitted
{
    public function __construct(public Review $review)
    {
    }
}
