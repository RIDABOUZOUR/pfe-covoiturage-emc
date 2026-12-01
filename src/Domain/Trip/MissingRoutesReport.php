<?php

namespace App\Domain\Trip;

/**
 * US-29 : ce qu'a fait ComputeMissingRoutes, trajet par trajet.
 */
final class MissingRoutesReport
{
    /** @var array<int, string> identifiant => « Agadir → Essaouira → Safi » */
    public array $itineraries = [];

    /** @var list<int> itinéraire enregistré */
    public array $computed = [];

    /** @var list<int> un tronçon n'a pas pu être calculé : le trajet reste sans distance */
    public array $failed = [];

    /** @var list<int> modifié, annulé ou déjà calculé entre-temps : rien n'est écrit */
    public array $skipped = [];
}
