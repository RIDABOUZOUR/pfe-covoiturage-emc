<?php

namespace App\Domain\Trip;

use App\Entity\City;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Recherche d'un passager (US-13) : de quelle ville à quelle ville, quel jour (heure de Casablanca), combien de places.
 */
#[ValidSearchCriteria]
final class SearchCriteria
{
    public const TIMEZONE = 'Africa/Casablanca';
    /** Une réservation compte de 1 à 4 places (US-16). */
    public const MAX_SEATS = 4;

    #[Assert\NotNull(message: 'Choisissez la ville de départ.')]
    public ?City $from = null;

    #[Assert\NotNull(message: 'Choisissez la ville d\'arrivée.')]
    public ?City $to = null;

    /** Jour de la montée ; seule la date compte, lue à l'heure de Casablanca. */
    #[Assert\NotNull(message: 'Choisissez une date.')]
    public ?\DateTimeImmutable $date = null;

    #[Assert\NotNull(message: 'Indiquez le nombre de places.')]
    #[Assert\Range(notInRangeMessage: 'Cherchez de {{ min }} à {{ max }} places.', min: 1, max: self::MAX_SEATS)]
    public ?int $seats = 1;

    public static function of(City $from, City $to, \DateTimeImmutable $date, int $seats = 1): self
    {
        $criteria = new self();
        $criteria->from = $from;
        $criteria->to = $to;
        $criteria->date = $date;
        $criteria->seats = $seats;

        return $criteria;
    }

    /** Début du jour demandé (minuit à Casablanca), en UTC. */
    public function dayStart(): \DateTimeImmutable
    {
        \assert(null !== $this->date);

        return new \DateTimeImmutable($this->date->format('Y-m-d'), new \DateTimeZone(self::TIMEZONE))
            ->setTimezone(new \DateTimeZone('UTC'));
    }

    /** Fin du jour demandé (minuit suivant à Casablanca, exclu), en UTC. */
    public function dayEnd(): \DateTimeImmutable
    {
        \assert(null !== $this->date);

        return new \DateTimeImmutable($this->date->format('Y-m-d').' +1 day', new \DateTimeZone(self::TIMEZONE))
            ->setTimezone(new \DateTimeZone('UTC'));
    }
}
