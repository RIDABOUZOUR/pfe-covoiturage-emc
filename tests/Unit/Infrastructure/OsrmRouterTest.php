<?php

namespace App\Tests\Unit\Infrastructure;

use App\Domain\Geography\GeoPoint;
use App\Domain\Routing\RoutingUnavailable;
use App\Infrastructure\Routing\OsrmRouter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * US-28 : la demande envoyée à OSRM et la lecture de sa réponse, sans Internet.
 */
final class OsrmRouterTest extends TestCase
{
    private const OK = '{"code":"Ok","routes":[{"distance":172954.6,"duration":7512.4,"geometry":{"type":"LineString","coordinates":[[-9.598107,30.427755],[-9.5,30.9],[-9.770873,31.508497]]}}]}';

    public function testLaDemandeVisLeTronconEnLongitudeLatitudeAvecUnTraceSimplifie(): void
    {
        $sent = null;
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $sent = ['method' => $method, 'url' => $url, 'headers' => $options['normalized_headers'] ?? []];

            return new MockResponse(self::OK);
        }, 'https://osrm.example');

        new OsrmRouter($client->withOptions(['headers' => ['User-Agent' => 'CovoiturageRegional/1.0 (tests)']]))->route(self::agadir(), self::essaouira());

        self::assertSame('GET', $sent['method']);
        self::assertSame('/route/v1/driving/-9.598100,30.427800;-9.769500,31.508500', parse_url($sent['url'], \PHP_URL_PATH));
        $query = [];
        parse_str((string) parse_url($sent['url'], \PHP_URL_QUERY), $query);
        self::assertSame(['overview' => 'simplified', 'geometries' => 'geojson', 'steps' => 'false'], $query);
        self::assertSame(['User-Agent: CovoiturageRegional/1.0 (tests)'], $sent['headers']['user-agent']);
    }

    public function testUneReponseValideDonneDistanceDureeEtTrace(): void
    {
        $leg = $this->routerAnswering(self::OK)->route(self::agadir(), self::essaouira());

        self::assertNotNull($leg);
        self::assertSame(172955, $leg->distanceM);
        self::assertSame(7512, $leg->durationS);
        self::assertSame([[-9.598107, 30.427755], [-9.5, 30.9], [-9.770873, 31.508497]], $leg->geometry);
    }

    public function testPasDItineraireDonneNull(): void
    {
        $response = new MockResponse('{"code":"NoRoute","message":"Impossible route between points"}', ['http_code' => 400]);

        self::assertNull(new OsrmRouter(new MockHttpClient($response, 'https://osrm.example'))->route(self::agadir(), self::essaouira()));
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function failures(): iterable
    {
        yield 'erreur 500' => [new MockResponse('oups', ['http_code' => 500])];
        yield 'erreur 429 en JSON' => [new MockResponse('{"code":"TooBig"}', ['http_code' => 429])];
        yield 'JSON illisible' => [new MockResponse('<html>')];
        yield 'réponse sans itinéraire' => [new MockResponse('{"code":"Ok","routes":[]}')];
        yield 'délai dépassé' => [new MockResponse([new \RuntimeException('timeout')])];
    }

    #[DataProvider('failures')]
    public function testUnePanneDuServiceEstSignalee(MockResponse $response): void
    {
        $this->expectException(RoutingUnavailable::class);

        new OsrmRouter(new MockHttpClient($response, 'https://osrm.example'))->route(self::agadir(), self::essaouira());
    }

    private function routerAnswering(string $json): OsrmRouter
    {
        return new OsrmRouter(new MockHttpClient(new MockResponse($json), 'https://osrm.example'));
    }

    private static function agadir(): GeoPoint
    {
        return new GeoPoint('30.4278', '-9.5981', 'Agadir');
    }

    private static function essaouira(): GeoPoint
    {
        return new GeoPoint('31.5085', '-9.7695', 'Essaouira');
    }
}
