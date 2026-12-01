<?php

namespace App\Security\Voter;

use App\Entity\Trip;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * US-04 / US-10 : seul le conducteur d'un trajet accède à sa fiche de gestion (passagers, téléphones).
 *
 * US-11 (modifier) et US-12 (annuler) ajouteront leurs attributs. L'administrateur n'est pas une exception :
 * il consulte les trajets depuis le back-office.
 *
 * @extends Voter<string, Trip>
 */
final class TripVoter extends Voter
{
    public const MANAGE = 'TRIP_MANAGE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::MANAGE === $attribute && $subject instanceof Trip;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User || null === $user->getId()) {
            return false;
        }

        return $subject->getDriver()->getId() === $user->getId();
    }
}
