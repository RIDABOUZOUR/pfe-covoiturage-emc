<?php

namespace App\Domain\Trip;

use Symfony\Component\Validator\Constraint;

/**
 * Règles de publication qui portent sur l'ensemble du trajet (US-08) :
 * horaires croissants, ville unique, départ dans le futur, places et prix.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class ValidTripPlan extends Constraint
{
    public string $timesInOrder = 'Chaque étape doit être après la précédente.';
    public string $cityOnce = 'Cette ville figure déjà dans le trajet.';
    public string $departureInFuture = 'Le départ doit être dans le futur.';
    public string $tooManySeats = 'Ce véhicule n\'offre que {{ seats }} places passagers.';
    public string $priceMissing = 'Indiquez le prix de ce tronçon.';
    public string $pricePositive = 'Le prix doit être supérieur à 0.';
    public string $priceTooHigh = 'Un tronçon coûte au plus {{ max }} par place.';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
