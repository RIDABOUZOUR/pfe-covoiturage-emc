<?php

namespace App\Tests\Factory;

use App\Domain\Geography\CityName;
use App\Domain\Geography\Region;
use App\Entity\City;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<City>
 */
final class CityFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return City::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'name' => 'Ville '.self::faker()->unique()->numberBetween(1, 1_000_000),
            'region' => Region::SoussMassa,
            'latitude' => '30.427800',
            'longitude' => '-9.598100',
        ];
    }

    protected function initialize(): static
    {
        // Comme SaveCity : le slug est toujours dérivé du nom.
        return $this->afterInstantiate(static function (City $city): void {
            $city->setSlug(CityName::slug($city->getName()));
        });
    }
}
