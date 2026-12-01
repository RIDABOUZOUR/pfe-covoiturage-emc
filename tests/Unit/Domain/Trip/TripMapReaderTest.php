<?php

namespace App\Tests\Unit\Domain\Trip;

use App\Domain\Trip\MapStop;
use App\Domain\Trip\TripMapReader;
use App\Entity\City;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * US-29 : ce que la carte d'un trajet affiche.
 */
final class TripMapReaderTest extends TestCase
{
    public function testLesEtapesSontPlaceesDansLOrdreAvecLeurRole(): void
    {
        $map = new TripMapReader()->read($this->trip(['Agadir', 'Essaouira', 'Safi'], '[[-9.6,30.4],[-9.7,31.5],[-9.2,32.3]]'));

        self::assertNotNull($map);
        self::assertSame('Carte du trajet Agadir → Essaouira → Safi', $map->label);
        self::assertSame(['Agadir', 'Essaouira', 'Safi'], array_map(static fn (MapStop $s): string => $s->name, $map->stops));
        self::assertSame([MapStop::ORIGIN, MapStop::STOP, MapStop::DESTINATION], array_map(static fn (MapStop $s): string => $s->role, $map->stops));
        self::assertSame(['name' => 'Agadir', 'lat' => 30.0, 'lng' => -9.0, 'role' => 'origin'], $map->stopsData()[0]);
    }

    public function testLeTraceEnregistreEstDecode(): void
    {
        $map = new TripMapReader()->read($this->trip(['Agadir', 'Essaouira'], '[[-9.6,30.4],[-9.7,31.5]]'));

        self::assertTrue($map?->hasRoute());
        self::assertSame([[-9.6, 30.4], [-9.7, 31.5]], $map->route);
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function missingRoutes(): iterable
    {
        yield 'jamais calculé' => [null];
        yield 'vide' => ['[]'];
        yield 'un seul point' => ['[[-9.6,30.4]]'];
        yield 'illisible' => ['{oups'];
        yield 'point mal formé' => ['[[-9.6,30.4],["a"]]'];
    }

    #[DataProvider('missingRoutes')]
    public function testSansTraceUtilisableLaCarteRelieLesEtapesEnLigneDroite(?string $geometry): void
    {
        $map = new TripMapReader()->read($this->trip(['Agadir', 'Essaouira'], $geometry));

        self::assertNotNull($map);
        self::assertFalse($map->hasRoute());
        self::assertNull($map->route);
    }

    public function testUneVilleSansPositionEstIgnoree(): void
    {
        $map = new TripMapReader()->read($this->trip(['Agadir', '?Nullepart', 'Safi'], null));

        self::assertNotNull($map);
        self::assertSame(['Agadir', 'Safi'], array_map(static fn (MapStop $s): string => $s->name, $map->stops));
        self::assertSame('Carte du trajet Agadir → Nullepart → Safi', $map->label, 'Le libellé garde tout l\'itinéraire.');
    }

    public function testMoinsDeDeuxEtapesPlaceesPasDeCarte(): void
    {
        self::assertNull(new TripMapReader()->read($this->trip(['Agadir', '?Nullepart'], null)));
    }

    /**
     * @param list<string> $names « ? » devant le nom : ville sans position
     */
    private function trip(array $names, ?string $geometry): Trip
    {
        $trip = new Trip(new User('d@example.test', 'x', 'D', 'R', '0600000000', new \DateTimeImmutable()), new Vehicle(new User('o@example.test', 'x', 'O', 'W', '0600000000', new \DateTimeImmutable()), 'Dacia', 'Logan', 'Gris', '12345-A-1', 4), 3, new \DateTimeImmutable());
        foreach ($names as $i => $name) {
            $city = new City();
            $city->setName(ltrim($name, '?'));
            if (!str_starts_with($name, '?')) {
                $city->setLatitude('30.000000');
                $city->setLongitude('-9.000000');
            }
            $trip->addStop($city, new \DateTimeImmutable(\sprintf('2026-12-02 %02d:00', 8 + $i)), 0 === $i ? null : 10_000);
        }
        $trip->setRoute(null === $geometry ? null : 1, null === $geometry ? null : 1, $geometry);

        return $trip;
    }
}
