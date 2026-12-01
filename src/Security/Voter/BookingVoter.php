<?php

namespace App\Security\Voter;

use App\Entity\Booking;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Une réservation ne se consulte que par son passager (US-15). Le conducteur voit ses passagers depuis la fiche
 * de son trajet, l'admin depuis le back-office.
 *
 * @extends Voter<string, Booking>
 */
final class BookingVoter extends Voter
{
    public const VIEW = 'BOOKING_VIEW';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VIEW === $attribute && $subject instanceof Booking;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User && null !== $user->getId() && $subject->getPassenger()->getId() === $user->getId();
    }
}
