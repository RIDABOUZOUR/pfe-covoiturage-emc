<?php

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * En test, toute requête HTTP reçoit cette réponse : aucun test n'appelle Internet (CLAUDE.md).
 * Nominatim « ne trouve rien » ; un test qui a besoin d'autre chose remplace le géocodeur ou le client.
 */
final class NoInternetResponseFactory
{
    public function __invoke(string $method, string $url): MockResponse
    {
        return new MockResponse('[]', ['http_code' => 200, 'response_headers' => ['Content-Type' => 'application/json']]);
    }
}
