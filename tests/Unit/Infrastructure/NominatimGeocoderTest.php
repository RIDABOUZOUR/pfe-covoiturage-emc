<?php

namespace App\Tests\Unit\Infrastructure;

use App\Domain\Geography\GeocodingUnavailable;
use App\Infrastructure\Geocoding\NominatimGeocoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * US-27 : la demande envoyée à Nominatim et la lecture de sa réponse, sans Internet.
 */
final class NominatimGeocoderTest extends TestCase
{
    public function testLaDemandeVisUneVilleMarocaineEtUnSeulResultat(): void
    {
        $sent = null;
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $sent = ['method' => $method, 'url' => $url, 'headers' => $options['normalized_headers'] ?? []];

            return new MockResponse('[]');
        }, 'https://nominatim.example');

        new NominatimGeocoder($client->withOptions(['headers' => ['User-Agent' => 'CovoiturageRegional/1.0 (tests)']]))->geocode('tiznit, maroc');

        self::assertSame('GET', $sent['method']);
        $query = [];
        parse_str((string) parse_url($sent['url'], \PHP_URL_QUERY), $query);
        self::assertSame('/search', parse_url($sent['url'], \PHP_URL_PATH));
        self::assertSame(['q' => 'tiznit, maroc', 'countrycodes' => 'ma', 'format' => 'jsonv2', 'limit' => '1', 'accept-language' => 'fr'], $query);
        self::assertSame(['User-Agent: CovoiturageRegional/1.0 (tests)'], $sent['headers']['user-agent']);
    }

    public function testUneReponseValideDonneUnPointASixDecimales(): void
    {
        $point = $this->geocoderAnswering('[{"lat":"29.6974","lon":"-9.7316","display_name":"Tiznit, Souss-Massa, Maroc"}]')->geocode('tiznit, maroc');

        self::assertNotNull($point);
        self::assertSame('29.697400', $point->latitude);
        self::assertSame('-9.731600', $point->longitude);
        self::assertSame('Tiznit, Souss-Massa, Maroc', $point->displayName);
    }

    public function testAucunResultatDonneNull(): void
    {
        self::assertNull($this->geocoderAnswering('[]')->geocode('xyz, maroc'));
    }

    public function testUnPointHorsDuMarocCompteCommeNonTrouve(): void
    {
        self::assertNull($this->geocoderAnswering('[{"lat":"48.8566","lon":"2.3522","display_name":"Paris"}]')->geocode('paris, maroc'));
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function failures(): iterable
    {
        yield 'erreur 500' => [new MockResponse('oups', ['http_code' => 500])];
        yield 'JSON illisible' => [new MockResponse('<html>')];
        yield 'délai dépassé' => [new MockResponse([new \RuntimeException('timeout')])];
    }

    #[DataProvider('failures')]
    public function testUnePanneDuServiceEstSignalee(MockResponse $response): void
    {
        $this->expectException(GeocodingUnavailable::class);

        new NominatimGeocoder(new MockHttpClient($response, 'https://nominatim.example'))->geocode('tiznit, maroc');
    }

    private function geocoderAnswering(string $json): NominatimGeocoder
    {
        return new NominatimGeocoder(new MockHttpClient(new MockResponse($json), 'https://nominatim.example'));
    }
}
