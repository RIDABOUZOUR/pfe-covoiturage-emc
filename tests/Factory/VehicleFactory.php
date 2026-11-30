<?php

namespace App\Tests\Factory;

use App\Entity\Vehicle;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Vehicle>
 */
final class VehicleFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Vehicle::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'owner' => UserFactory::new(),
            'brand' => self::faker()->randomElement(['Dacia', 'Renault', 'Peugeot', 'Hyundai', 'Toyota']),
            'model' => self::faker()->randomElement(['Logan', 'Clio', '208', 'Accent', 'Corolla']),
            'color' => self::faker()->randomElement(['Gris', 'Blanc', 'Noir', 'Bleu']),
            'plate' => self::faker()->unique()->numerify('#####-B-##'),
            'seats' => 4,
        ];
    }
}
