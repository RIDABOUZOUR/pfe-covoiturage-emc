<?php

namespace App\Domain\Routing;

/**
 * US-28 : le service d'itinéraire (OSRM) ne répond pas, ou répond mal. Rien n'est conservé : on pourra réessayer.
 */
final class RoutingUnavailable extends \RuntimeException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Le calcul d\'itinéraire ne répond pas. Saisissez les prix à la main.', 0, $previous);
    }
}
