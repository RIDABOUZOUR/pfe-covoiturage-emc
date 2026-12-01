<?php

namespace App\Tests\Integration\Infrastructure;

use App\Domain\Geography\GeoPoint;
use App\Domain\Routing\RouteLeg;
use App\Domain\Routing\RoutePlanner;
use App\Domain\Routing\Router;
use App\Domain\Routing\RoutingUnavailable;
use App\Entity\City;
use App\Infrastructure\Routing\CachedRouter;
use App\Repository\RouteCacheRepository;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-28 : un même tronçon n'est jamais demandé deux fois à OSRM, et au plus une demande part par seconde.
 */
final class CachedRouterTest extends KernelTestCase
{
    use ResetDatabase;

    private RateLimiterFactory $limiter;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->limiter = new RateLimiterFactory(['id' => 'osrm', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 second'], new InMemoryStorage());
    }

    public function testUnMemeTronconNEstDemandeQuUneFois(): void
    {
        $inner = $this->inner(static fn (): RouteLeg => new RouteLeg(172955, 7512, [[-9.5981, 30.4278], [-9.7695, 31.5085]]));
        $router = $this->router($inner);

        $first = $router->route(self::agadir(), self::essaouira());
        $second = $router->route(self::agadir(), self::essaouira());

        self::assertSame(1, $inner->calls);
        self::assertEquals($first, $second);
        self::assertSame(172955, $second?->distanceM);
        self::assertSame([[-9.5981, 30.4278], [-9.7695, 31.5085]], $second->geometry);
        self::assertNotNull(self::getContainer()->get(RouteCacheRepository::class)->findOneByKey('30.427800,-9.598100;31.508500,-9.769500'));
    }

    public function testLeSensInverseEstUnAutreTroncon(): void
    {
        $inner = $this->inner(static fn (): RouteLeg => new RouteLeg(173000, 7500));
        $router = $this->router($inner);

        $router->route(self::agadir(), self::essaouira());
        $router->route(self::essaouira(), self::agadir());

        self::assertSame(2, $inner->calls);
    }

    public function testUneVilleDeplaceeEstRedemandee(): void
    {
        $inner = $this->inner(static fn (): RouteLeg => new RouteLeg(173000, 7500));
        $router = $this->router($inner);

        $router->route(self::agadir(), self::essaouira());
        $router->route(new GeoPoint('30.4200', '-9.6000', 'Agadir'), self::essaouira());

        self::assertSame(2, $inner->calls);
    }

    public function testPasDItineraireEstConserveEtPasRedemande(): void
    {
        $inner = $this->inner(static fn (): ?RouteLeg => null);
        $router = $this->router($inner);

        self::assertNull($router->route(self::agadir(), self::essaouira()));
        self::assertNull($router->route(self::agadir(), self::essaouira()));

        self::assertSame(1, $inner->calls);
    }

    public function testUnePanneNEstPasConserveeEtLaDemandeSuivanteReessaie(): void
    {
        $answers = new \ArrayIterator([new RoutingUnavailable(), new RouteLeg(173000, 7500)]);
        $inner = $this->inner(static function () use ($answers): RouteLeg {
            $answer = $answers->current();
            $answers->next();
            if ($answer instanceof RoutingUnavailable) {
                throw $answer;
            }

            return $answer;
        });
        $router = $this->router($inner);

        try {
            $router->route(self::agadir(), self::essaouira());
            self::fail('La panne aurait dû être signalée.');
        } catch (RoutingUnavailable) {
        }
        self::assertNull(self::getContainer()->get(RouteCacheRepository::class)->findOneByKey(CachedRouter::key(self::agadir(), self::essaouira())));

        self::assertSame(173000, $router->route(self::agadir(), self::essaouira())?->distanceM);
        self::assertSame(2, $inner->calls);
    }

    public function testUneEstimationNEstJamaisConserveeEtOsrmEstRedemande(): void
    {
        // US-30 : l'estimation est faite au-dessus du cache ; quand OSRM revient, le vrai itinéraire est demandé.
        $inner = $this->inner(static fn (): RouteLeg => throw new RoutingUnavailable());
        $planner = new RoutePlanner($this->router($inner));
        $cities = [self::city('Agadir', '30.427800', '-9.598100'), self::city('Essaouira', '31.508500', '-9.759500')];

        $first = $planner->legs($cities);
        $second = $planner->legs($cities);

        self::assertTrue($first[0]?->estimated);
        self::assertTrue($second[0]?->estimated);
        self::assertSame(2, $inner->calls);
        self::assertNull(self::getContainer()->get(RouteCacheRepository::class)->findOneByKey('30.427800,-9.598100;31.508500,-9.759500'));
    }

    public function testDeuxTronconsDifferentsSontEspacesDUneSeconde(): void
    {
        $router = $this->router($this->inner(static fn (): RouteLeg => new RouteLeg(1000, 60)));

        $start = microtime(true);
        $router->route(self::agadir(), self::essaouira());
        $router->route(self::essaouira(), self::agadir());

        self::assertGreaterThanOrEqual(0.5, microtime(true) - $start, 'La seconde demande aurait dû attendre son tour.');
    }

    /**
     * @param \Closure(): ?RouteLeg $answer
     */
    private function inner(\Closure $answer): object
    {
        return new class($answer) implements Router {
            public int $calls = 0;

            /** @param \Closure(): ?RouteLeg $answer */
            public function __construct(private readonly \Closure $answer)
            {
            }

            public function route(GeoPoint $from, GeoPoint $to): ?RouteLeg
            {
                ++$this->calls;

                return ($this->answer)();
            }
        };
    }

    private function router(Router $inner): CachedRouter
    {
        $container = self::getContainer();

        return new CachedRouter($inner, $container->get(RouteCacheRepository::class), $this->limiter, $container->get(ClockInterface::class), new NullLogger());
    }

    private static function agadir(): GeoPoint
    {
        return new GeoPoint('30.4278', '-9.5981', 'Agadir');
    }

    private static function essaouira(): GeoPoint
    {
        return new GeoPoint('31.5085', '-9.7695', 'Essaouira');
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
