<?php

namespace App\Domain\Review;

/**
 * Avis refusé pour une raison métier (US-24, US-25). Le message s'adresse à l'auteur et s'affiche tel quel.
 */
final class ReviewRefused extends \DomainException
{
    public static function notYours(): self
    {
        return new self('Vous ne pouvez noter que l\'autre partie de vos propres trajets.');
    }

    public static function notCompleted(): self
    {
        return new self('Vous pourrez laisser un avis une fois le trajet effectué.');
    }

    public static function tooLate(): self
    {
        return new self(\sprintf('Le délai de %d jours pour laisser un avis est passé.', ReviewPolicy::WINDOW_DAYS));
    }

    public static function alreadyReviewed(): self
    {
        return new self('Vous avez déjà laissé un avis.');
    }

    public static function invalid(string $message): self
    {
        return new self($message);
    }
}
