<?php

namespace App\Tests\Integration\Infrastructure;

use App\Domain\Geography\Geocoder;
use App\Domain\Geography\GeocodingUnavailable;
use App\Domain\Geography\GeoPoint;
use App\Infrastructure\Geocoding\CachedGeocoder;
use App\Repository\GeocodeCacheRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-27 : une même ville n'est jamais demandée deux fois à Nominatim, et au plus une demande part par seconde.
 */
final class CachedGeocoderTest extends KernelTestCase
{
    use ResetDatabase;

    private RateLimiterFactory $limiter;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->limiter = new RateLimiterFactory(['id' => 'nominatim', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 second'], new InMemoryStorage());
    }

    public function testUneMemeVilleMemeEcriteAutrementNEstDemandeeQuUneFois(): void
    {
        $inner = $this->inner(static fn (): GeoPoint => new GeoPoint('29.6974', '-9.7316', 'Tiznit, Souss-Massa, Maroc'));
        $geocoder = $this->geocoder($inner);

        $first = $geocoder->geocode('Tiznit');
        $second = $geocoder->geocode('  tiznit ');

        self::assertSame(1, $inner->calls);
        self::assertSame(['tiznit, maroc'], $inner->queries);
        self::assertEquals($first, $second);
        self::assertSame('29.697400', $second?->latitude);
        self::assertNotNull(self::getContainer()->get(GeocodeCacheRepository::class)->findOneByQuery('tiznit, maroc'));
    }

    public function testUneVilleIntrouvableEstConserveeEtPasRedemandee(): void
    {
        $inner = $this->inner(static fn (): ?GeoPoint => null);
        $geocoder = $this->geocoder($inner);

        self::assertNull($geocoder->geocode('Villeinconnue'));
        self::assertNull($geocoder->geocode('Villeinconnue'));

        self::assertSame(1, $inner->calls);
    }

    public function testUnePanneNEstPasConserveeEtLaDemandeSuivanteReessaie(): void
    {
        // Le service est en panne à la première demande, puis répond.
        $answers = new \ArrayIterator([new GeocodingUnavailable(), new GeoPoint('30.4278', '-9.5981', 'Agadir')]);
        $inner = $this->inner(static function () use ($answers): GeoPoint {
            $answer = $answers->current();
            $answers->next();
            if ($answer instanceof GeocodingUnavailable) {
                throw $answer;
            }

            return $answer;
        });
        $geocoder = $this->geocoder($inner);

        try {
            $geocoder->geocode('Agadir');
            self::fail('La panne aurait dû être signalée.');
        } catch (GeocodingUnavailable) {
        }
        self::assertNull(self::getContainer()->get(GeocodeCacheRepository::class)->findOneByQuery('agadir, maroc'));

        self::assertSame('30.427800', $geocoder->geocode('Agadir')?->latitude);
        self::assertSame(2, $inner->calls);
    }

    public function testUneReponseDuCacheNeConsommePasLaLimite(): void
    {
        $geocoder = $this->geocoder($this->inner(static fn (): GeoPoint => new GeoPoint('29.6974', '-9.7316', 'Tiznit')));
        $geocoder->geocode('Tiznit');
        $geocoder->geocode('Tiznit');
        $geocoder->geocode('Tiznit');

        // Une seule demande a consommé la fenêtre : la suivante attendrait au plus une seconde, pas trois.
        $wait = $this->limiter->create('nominatim')->reserve(1)->getWaitDuration();
        self::assertGreaterThan(0, $wait);
        self::assertLessThanOrEqual(1.0, $wait);
    }

    public function testDeuxVillesDifferentesSontEspaceesDUneSeconde(): void
    {
        $geocoder = $this->geocoder($this->inner(static fn (): GeoPoint => new GeoPoint('30.0', '-9.0', 'Ville')));

        $start = microtime(true);
        $geocoder->geocode('Tiznit');
        $geocoder->geocode('Taroudant');

        self::assertGreaterThanOrEqual(0.5, microtime(true) - $start, 'La seconde demande aurait dû attendre son tour.');
    }

    /**
     * @param \Closure(string): ?GeoPoint $answer
     */
    private function inner(\Closure $answer): object
    {
        return new class($answer) implements Geocoder {
            public int $calls = 0;
            /** @var list<string> */
            public array $queries = [];

            /** @param \Closure(string): ?GeoPoint $answer */
            public function __construct(private readonly \Closure $answer)
            {
            }

            public function geocode(string $cityName): ?GeoPoint
            {
                ++$this->calls;
                $this->queries[] = $cityName;

                return ($this->answer)($cityName);
            }
        };
    }

    private function geocoder(Geocoder $inner): CachedGeocoder
    {
        $container = self::getContainer();

        return new CachedGeocoder(
            $inner,
            $container->get(GeocodeCacheRepository::class),
            $container->get(EntityManagerInterface::class),
            $this->limiter,
            $container->get(ClockInterface::class),
            new NullLogger(),
        );
    }
}
