<?php

namespace App\Tests\Functional;

use App\Domain\Trip\TripStatus;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-06 / US-08 : l'administrateur consulte les trajets ; les places restent en lecture seule.
 */
final class TripAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
    }

    public function testLaListeMontreLItineraireEtLeStatut(): void
    {
        $this->trip('Agadir', 'Casablanca');

        $this->client->request('GET', '/admin/trip');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'Agadir → Casablanca');
        self::assertSelectorTextContains('table', 'Publié');
    }

    public function testLaListeSeFiltreParStatut(): void
    {
        $this->trip('Agadir', 'Casablanca');
        $this->trip('Safi', 'Essaouira', TripStatus::Cancelled);

        $this->client->request('GET', '/admin/trip', ['filters' => ['status' => ['comparison' => '=', 'value' => 'cancelled']]]);

        self::assertSelectorTextContains('table', 'Safi → Essaouira');
        self::assertSelectorTextNotContains('table', 'Agadir → Casablanca');
    }

    public function testLaListeSeRechercheParImmatriculation(): void
    {
        $this->trip('Agadir', 'Casablanca', plate: '11111-A-1');
        $this->trip('Safi', 'Essaouira', plate: '22222-B-2');

        $this->client->request('GET', '/admin/trip', ['query' => '11111']);

        self::assertSelectorTextContains('table', 'Agadir → Casablanca');
        self::assertSelectorTextNotContains('table', 'Safi → Essaouira');
    }

    public function testLeFiltreParConducteurSAffiche(): void
    {
        $this->trip('Agadir', 'Casablanca');
        UserFactory::createOne(['firstName' => 'Youssef', 'lastName' => 'Alaoui', 'email' => 'youssef@example.ma']);

        $this->client->request('GET', '/admin/trip/render-filters');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Youssef Alaoui (youssef@example.ma)');
    }

    public function testLaFicheMontreLOccupationDeChaqueTroncon(): void
    {
        $id = $this->trip('Agadir', 'Casablanca');

        $this->client->request('GET', \sprintf('/admin/trip/%d', $id));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Places réservées');
        self::assertSelectorTextContains('body', '150,00');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function forbiddenActions(): iterable
    {
        yield 'création' => ['GET', '/admin/trip/new'];
        yield 'modification' => ['GET', '/admin/trip/%d/edit'];
        yield 'suppression' => ['POST', '/admin/trip/%d/delete'];
    }

    #[DataProvider('forbiddenActions')]
    public function testLesTrajetsNeSontNiCreesNiModifiesNiSupprimesDepuisLeBackOffice(string $method, string $url): void
    {
        $id = $this->trip('Agadir', 'Casablanca');

        $this->client->request($method, \sprintf($url, $id));

        self::assertResponseStatusCodeSame(403);
    }

    public function testUnNonAdministrateurNAccedePasAuxTrajets(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/admin/trip');

        self::assertResponseStatusCodeSame(403);
    }

    private function trip(string $from, string $to, TripStatus $status = TripStatus::Published, ?string $plate = null): ?int
    {
        $vehicle = null === $plate ? VehicleFactory::createOne() : VehicleFactory::createOne(['plate' => $plate]);

        return TripFactory::new()
            ->with(['stops' => [
                [CityFactory::createOne(['name' => $from]), new \DateTimeImmutable('+1 day'), null],
                [CityFactory::createOne(['name' => $to]), new \DateTimeImmutable('+1 day 3 hours'), 15_000],
            ]])
            ->create(['vehicle' => $vehicle, 'status' => $status])
            ->getId();
    }
}
