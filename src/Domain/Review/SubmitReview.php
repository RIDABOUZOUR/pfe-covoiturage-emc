<?php

namespace App\Domain\Review;

use App\Domain\Review\Event\ReviewSubmitted;
use App\Entity\Booking;
use App\Entity\Review;
use App\Entity\User;
use App\Repository\ReviewRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Publie un avis (US-24 : le passager note le conducteur ; US-25 : le conducteur note son passager), selon
 * ReviewPolicy. Un avis par réservation et par sens : vérifié avant l'écriture, puis garanti par la clé unique,
 * qui transforme un double envoi simultané en « déjà laissé ».
 */
final readonly class SubmitReview
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ReviewRepository $reviews,
        private ReviewPolicy $policy,
        private ValidatorInterface $validator,
        private ClockInterface $clock,
        private EventDispatcherInterface $dispatcher,
    ) {
    }

    /**
     * @throws ReviewRefused avec un message pour l'auteur
     */
    public function __invoke(User $author, Booking $booking, ReviewDirection $direction, ReviewData $data): Review
    {
        $violations = $this->validator->validate($data);
        if (\count($violations) > 0) {
            throw ReviewRefused::invalid((string) $violations[0]->getMessage());
        }
        $now = $this->clock->now();
        $this->policy->check($author, $booking, $direction, $now);
        if (null !== $this->reviews->findOneFor($booking, $direction)) {
            throw ReviewRefused::alreadyReviewed();
        }

        $comment = trim((string) $data->comment);
        $review = new Review($booking, $direction, (int) $data->rating, '' === $comment ? null : $comment, $now);
        try {
            $this->entityManager->persist($review);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw ReviewRefused::alreadyReviewed();
        }

        $this->dispatcher->dispatch(new ReviewSubmitted($review));

        return $review;
    }
}
