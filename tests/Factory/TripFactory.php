<?php

namespace App\Tests\Factory;

use App\Domain\Trip\TripStatus;
use App\Entity\City;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use Symfony\Component\Clock\Clock;
use Zenstruck\Foundry\Factory;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée des trajets sans passer par PublishTrip, pour pouvoir aussi fabriquer des trajets passés ou annulés.
 *
 * Attribut « stops » : liste de [City|CityFactory, \DateTimeImmutable, ?int prix en centimes depuis l'étape précédente].
 *
 * @extends PersistentObjectFactory<Trip>
 */
final class TripFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Trip::class;
    }

    /**
     * Raccourci : un trajet entre des villes, toutes les 2 heures à partir de $departure, à 100 DH le tronçon.
     *
     * @param list<City> $cities
     */
    public function through(array $cities, \DateTimeImmutable $departure): static
    {
        $stops = [];
        foreach ($cities as $i => $city) {
            $stops[] = [$city, $departure->modify(\sprintf('+%d hours', 2 * $i)), 0 === $i ? null : 10_000];
        }

        return $this->with(['stops' => $stops]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        $departure = Clock::get()->now()->modify('+1 day')->setTime(8, 0);

        return [
            'vehicle' => VehicleFactory::new(),
            'driver' => null,
            'totalSeats' => 3,
            'status' => TripStatus::Published,
            'createdAt' => Clock::get()->now(),
            'stops' => [
                [CityFactory::new(), $departure, null],
                [CityFactory::new(), $departure->modify('+3 hours'), 15_000],
            ],
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Trip {
            $vehicle = $attributes['vehicle'];
            \assert($vehicle instanceof Vehicle);
            $driver = $attributes['driver'] ?? $vehicle->getOwner();
            \assert($driver instanceof User);

            $trip = new Trip($driver, $vehicle, $attributes['totalSeats'], $attributes['createdAt']);
            foreach ($attributes['stops'] as [$city, $at, $priceCents]) {
                $trip->addStop($city instanceof Factory ? $city->create() : $city, $at, $priceCents);
            }
            $trip->setStatus($attributes['status']);

            return $trip;
        });
    }
}
