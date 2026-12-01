<?php

namespace App\Tests\Unit\Domain\Routing;

use App\Domain\Geography\GeoPoint;
use App\Domain\Routing\RouteLeg;
use App\Domain\Routing\RoutePlanner;
use App\Domain\Routing\Router;
use App\Domain\Routing\RoutingUnavailable;
use App\Entity\City;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * US-30 : un tronçon qui ne peut pas être calculé est estimé, sans jamais lever d'erreur.
 */
final class RoutePlannerTest extends TestCase
{
    public function testUnItineraireRoutierNEstPasMarqueEstime(): void
    {
        $legs = new RoutePlanner($this->router(new RouteLeg(173_000, 7_500)))->legs([self::agadir(), self::essaouira()]);

        self::assertNotNull($legs[0]);
        self::assertFalse($legs[0]->estimated);
        self::assertSame(173_000, $legs[0]->distanceM);
    }

    public function testPasDItineraireDonneUneEstimation(): void
    {
        $legs = new RoutePlanner($this->router(null))->legs([self::agadir(), self::essaouira()]);

        self::assertEquals([RouteLeg::estimated(157_495)], $legs);
    }

    public function testUnServiceEnPanneDonneUneEstimation(): void
    {
        $legs = new RoutePlanner($this->router(new RoutingUnavailable()))->legs([self::agadir(), self::essaouira()]);

        self::assertEquals([RouteLeg::estimated(157_495)], $legs);
    }

    public function testUneErreurInattendueEstJournaliseeEtDonneUneEstimation(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $levels = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->levels[] = (string) $level;
            }
        };

        $legs = new RoutePlanner($this->router(new \RuntimeException('base indisponible')), logger: $logger)->legs([self::agadir(), self::essaouira()]);

        self::assertEquals([RouteLeg::estimated(157_495)], $legs);
        self::assertSame(['error'], $logger->levels);
    }

    public function testUneVilleSansPositionDonneNull(): void
    {
        $nowhere = new City();
        $nowhere->setName('Nullepart');

        $legs = new RoutePlanner($this->router(null))->legs([self::agadir(), $nowhere]);

        self::assertSame([null], $legs);
    }

    private function router(RouteLeg|\Throwable|null $answer): Router
    {
        return new class($answer) implements Router {
            public function __construct(private readonly RouteLeg|\Throwable|null $answer)
            {
            }

            public function route(GeoPoint $from, GeoPoint $to): ?RouteLeg
            {
                if ($this->answer instanceof \Throwable) {
                    throw $this->answer;
                }

                return $this->answer;
            }
        };
    }

    private static function agadir(): City
    {
        return self::city('Agadir', '30.427800', '-9.598100');
    }

    private static function essaouira(): City
    {
        return self::city('Essaouira', '31.508500', '-9.759500');
    }

    private static function city(string $name, string $latitude, string $longitude): City
    {
        $city = new City();
        $city->setName($name);
        $city->setLatitude($latitude);
        $city->setLongitude($longitude);

        return $city;
    }
}
