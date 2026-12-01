<?php

namespace App\Security\Voter;

use App\Entity\User;
use App\Entity\Vehicle;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * US-04 : seul le propriétaire d'un véhicule peut le modifier ou le supprimer.
 * Un véhicule archivé (US-08) n'est plus modifiable ni supprimable par personne depuis le site.
 *
 * Modèle à suivre pour les trajets (US-11/12) et les réservations (US-22) :
 * un voter par ressource, utilisé par #[IsGranted(XxxVoter::EDIT, 'xxx')] sur la route.
 * L'administrateur n'est pas une exception : il agit depuis le back-office (US-06).
 *
 * @extends Voter<string, Vehicle>
 */
final class VehicleVoter extends Voter
{
    public const EDIT = 'VEHICLE_EDIT';
    public const DELETE = 'VEHICLE_DELETE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::EDIT, self::DELETE], true) && $subject instanceof Vehicle;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User || null === $user->getId() || $subject->isArchived()) {
            return false;
        }

        return $subject->getOwner()->getId() === $user->getId();
    }
}
