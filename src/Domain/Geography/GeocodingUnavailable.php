<?php

namespace App\Domain\Geography;

/**
 * US-27 : le service de localisation ne répond pas (délai dépassé, erreur, réponse illisible). L'administrateur
 * saisit alors la position à la main ; rien n'est conservé, pour pouvoir réessayer.
 */
final class GeocodingUnavailable extends \RuntimeException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Le service de localisation ne répond pas. Saisissez la position à la main.', 0, $previous);
    }
}
