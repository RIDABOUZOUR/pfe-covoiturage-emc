<?php

namespace App\Tests\Unit\Domain\Trip;

use App\Domain\Geography\GeoPoint;
use App\Domain\Routing\RouteLeg;
use App\Domain\Routing\RoutePlanner;
use App\Domain\Routing\Router;
use App\Domain\Routing\RoutingUnavailable;
use App\Domain\Trip\PriceSuggester;
use App\Domain\Trip\SuggestedPrice;
use App\Domain\Trip\SuggestPrices;
use App\Entity\City;
use PHPUnit\Framework\TestCase;

/**
 * US-28 : un prix suggéré par tronçon ; un tronçon impossible à calculer n'empêche pas les autres.
 */
final class SuggestPricesTest extends TestCase
{
    public function testChaqueTronconRecoitSonPrixSaDistanceEtSaDuree(): void
    {
        $router = $this->router(['Agadir>Essaouira' => new RouteLeg(173_000, 7_500), 'Essaouira>Safi' => new RouteLeg(128_400, 6_000)]);

        $prices = new SuggestPrices(new RoutePlanner($router), new PriceSuggester())([self::city('Agadir'), self::city('Essaouira'), self::city('Safi')]);

        self::assertEquals([new SuggestedPrice(12_500, 173_000, 7_500), new SuggestedPrice(9_000, 128_400, 6_000)], $prices);
        self::assertSame(['Agadir>Essaouira', 'Essaouira>Safi'], $router->asked);
    }

    public function testUnTronconEnPanneOuSansItineraireVautNullSansBloquerLesAutres(): void
    {
        $router = $this->router(['Agadir>Essaouira' => new RoutingUnavailable(), 'Essaouira>Safi' => null, 'Safi>Casablanca' => new RouteLeg(250_000, 9_000)]);

        $prices = new SuggestPrices(new RoutePlanner($router), new PriceSuggester())([self::city('Agadir'), self::city('Essaouira'), self::city('Safi'), self::city('Casablanca')]);

        self::assertEquals([null, null, new SuggestedPrice(17_500, 250_000, 9_000)], $prices);
    }

    public function testUneVilleSansPositionDonneNullSansDemande(): void
    {
        $router = $this->router([]);
        $nowhere = self::city('Nulle part');
        $nowhere->setLatitude(null);

        $prices = new SuggestPrices(new RoutePlanner($router), new PriceSuggester())([self::city('Agadir'), $nowhere]);

        self::assertSame([null], $prices);
        self::assertSame([], $router->asked);
    }

    private static function city(string $name): City
    {
        $city = new City();
        $city->setName($name);
        $city->setLatitude('30.000000');
        $city->setLongitude('-9.000000');

        return $city;
    }

    /**
     * @param array<string, RouteLeg|RoutingUnavailable|null> $answers clés « Départ>Arrivée »
     */
    private function router(array $answers): object
    {
        return new class($answers) implements Router {
            /** @var list<string> */
            public array $asked = [];

            /** @param array<string, RouteLeg|RoutingUnavailable|null> $answers */
            public function __construct(private readonly array $answers)
            {
            }

            public function route(GeoPoint $from, GeoPoint $to): ?RouteLeg
            {
                $key = $from->displayName.'>'.$to->displayName;
                $this->asked[] = $key;
                $answer = $this->answers[$key] ?? null;
                if ($answer instanceof RoutingUnavailable) {
                    throw $answer;
                }

                return $answer;
            }
        };
    }
}
