<?php

namespace App\Tests\Support;

use App\Domain\Geography\GeoPoint;
use App\Domain\Routing\RouteLeg;
use App\Domain\Routing\Router;
use App\Domain\Routing\RoutingUnavailable;

/**
 * Faux calcul d'itinéraire (US-28) : réponses par tronçon « Départ>Arrivée » (noms des villes), et la liste des
 * tronçons demandés. Un tronçon absent n'a pas d'itinéraire ; `$down` simule une panne générale.
 */
final class StubRouter implements Router
{
    /** @var list<string> */
    public array $asked = [];

    /**
     * @param array<string, RouteLeg|RoutingUnavailable|null> $answers
     */
    public function __construct(private readonly array $answers = [], private readonly bool $down = false)
    {
    }

    public function route(GeoPoint $from, GeoPoint $to): ?RouteLeg
    {
        $key = $from->displayName.'>'.$to->displayName;
        $this->asked[] = $key;
        $answer = $this->down ? new RoutingUnavailable() : ($this->answers[$key] ?? null);
        if ($answer instanceof RoutingUnavailable) {
            throw $answer;
        }

        return $answer;
    }
}
