<?php

namespace App\Security\Voter;

use App\Entity\User;
use App\Repository\VehicleRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * IS_DRIVER : l'utilisateur possède au moins un véhicule (US-03).
 *
 * Le statut n'est pas stocké dans les rôles : il est déduit des véhicules, il ne peut donc pas se désynchroniser.
 *
 * @extends Voter<string, mixed>
 */
final class DriverVoter extends Voter
{
    public const IS_DRIVER = 'IS_DRIVER';

    public function __construct(private readonly VehicleRepository $vehicles)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::IS_DRIVER === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $this->vehicles->ownerHasAny($user);
    }
}
