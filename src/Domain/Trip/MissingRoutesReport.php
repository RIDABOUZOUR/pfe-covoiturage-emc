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

    /** @var list<int> OSRM indisponible : distance estimée à vol d'oiseau enregistrée (US-30) */
    public array $estimated = [];

    /** @var list<int> rien de mieux à enregistrer : ville sans position, ou OSRM encore en panne pour un trajet estimé */
    public array $failed = [];

    /** @var list<int> modifié, annulé ou déjà calculé entre-temps : rien n'est écrit */
    public array $skipped = [];
}
