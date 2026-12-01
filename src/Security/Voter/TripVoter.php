<?php

namespace App\Security\Voter;

use App\Entity\Trip;
use App\Entity\User;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * US-04 / US-10 : seul le conducteur d'un trajet accède à sa fiche de gestion (passagers, téléphones).
 * US-11 / US-12 : il ne le modifie ou ne l'annule que s'il est publié et pas encore parti. L'administrateur n'est pas une exception :
 * il consulte les trajets depuis le back-office.
 *
 * @extends Voter<string, Trip>
 */
final class TripVoter extends Voter
{
    public const MANAGE = 'TRIP_MANAGE';
    public const EDIT = 'TRIP_EDIT';
    public const CANCEL = 'TRIP_CANCEL';

    public function __construct(private readonly ClockInterface $clock)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::MANAGE, self::EDIT, self::CANCEL], true) && $subject instanceof Trip;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User || null === $user->getId()) {
            return false;
        }

        if ($subject->getDriver()->getId() !== $user->getId()) {
            return false;
        }

        return self::MANAGE === $attribute || $subject->isEditableAt($this->clock->now());
    }
}
