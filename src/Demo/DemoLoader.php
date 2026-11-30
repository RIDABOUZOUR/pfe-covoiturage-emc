<?php

namespace App\Demo;

use App\Domain\Geography\CityName;
use App\Domain\Geography\SaveCity;
use App\Entity\City;
use App\Repository\CityRepository;

/**
 * Charge les données de démonstration. Idempotent : ne crée que ce qui manque, on peut le relancer sans risque.
 *
 * N'utilise pas Foundry (installé en dev et en test seulement) : il doit fonctionner dans l'image Docker du niveau 5.
 */
final readonly class DemoLoader
{
    public function __construct(
        private CityRepository $cities,
        private SaveCity $saveCity,
    ) {
    }

    /**
     * @return int nombre de villes créées
     */
    public function loadCities(): int
    {
        $created = 0;

        foreach (DemoCities::all() as $data) {
            if (null !== $this->cities->findOneBySlug(CityName::slug($data['name']))) {
                continue;
            }

            $city = new City();
            $city->setName($data['name']);
            $city->setRegion($data['region']);
            $city->setLatitude($data['latitude']);
            $city->setLongitude($data['longitude']);
            ($this->saveCity)($city);
            ++$created;
        }

        return $created;
    }
}
