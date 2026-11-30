<?php

namespace App\Tests\Functional;

use App\Domain\Geography\Region;
use App\Repository\CityRepository;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-05 : l'administrateur gère les villes depuis le back-office.
 */
final class CityAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testLAdministrateurCreeUneVilleQuiApparaitDansLaListe(): void
    {
        $this->loginAsAdmin();

        $this->submitNewCity(['name' => '  Béni   Mellal ', 'region' => Region::BeniMellalKhenifra->value]);

        self::assertResponseRedirects();
        $city = self::getContainer()->get(CityRepository::class)->findOneBySlug('beni-mellal');
        self::assertNotNull($city);
        self::assertSame('Béni Mellal', $city->getName());

        $this->client->request('GET', '/admin/city');
        self::assertSelectorTextContains('table', 'Béni Mellal');
        self::assertSelectorTextContains('table', 'Béni Mellal-Khénifra');
    }

    public function testUnNomDejaPrisEstRefuseAvecUnMessageClair(): void
    {
        CityFactory::createOne(['name' => 'Fès']);
        $this->loginAsAdmin();

        $this->submitNewCity(['name' => 'FES']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name=City]', 'Une ville porte déjà ce nom.');
        self::assertSame(1, self::getContainer()->get(CityRepository::class)->count());
    }

    public function testDesCoordonneesInverseesSontRefusees(): void
    {
        $this->loginAsAdmin();

        $this->submitNewCity(['latitude' => '-9.598100', 'longitude' => '30.427800']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name=City]', 'vérifiez que latitude et longitude ne sont pas inversées');
    }

    public function testLaListeSeRechercheParNomEtSeFiltreParRegion(): void
    {
        CityFactory::createOne(['name' => 'Agadir', 'region' => Region::SoussMassa]);
        CityFactory::createOne(['name' => 'Fès', 'region' => Region::FesMeknes]);
        $this->loginAsAdmin();

        $this->client->request('GET', '/admin/city', ['query' => 'fes']);
        self::assertSelectorTextContains('table', 'Fès');
        self::assertSelectorTextNotContains('table', 'Agadir');

        $this->client->request('GET', '/admin/city', ['filters' => ['region' => ['comparison' => '=', 'value' => Region::SoussMassa->value]]]);
        self::assertSelectorTextContains('table', 'Agadir');
        self::assertSelectorTextNotContains('table', 'Fès');
    }

    public function testUnUtilisateurQuiNEstPasAdministrateurNeGerePasLesVilles(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/admin/city');

        self::assertResponseStatusCodeSame(403);
    }

    private function loginAsAdmin(): void
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
    }

    /**
     * Les boutons d'EasyAdmin sont hors du <form> : on poste ses valeurs avec celle du bouton « Créer ».
     *
     * @param array<string, string> $overrides
     */
    private function submitNewCity(array $overrides = []): void
    {
        $crawler = $this->client->request('GET', '/admin/city/new');
        $form = $crawler->filter('form[name=City]')->form();

        $values = $form->getPhpValues();
        $values['City'] = array_merge($values['City'], [
            'name' => 'Tiznit',
            'region' => Region::SoussMassa->value,
            'latitude' => '29.697400',
            'longitude' => '-9.731600',
        ], $overrides);
        $values['ea'] = ['newForm' => ['btn' => 'saveAndReturn']];

        $this->client->request('POST', $form->getUri(), $values);
    }
}
