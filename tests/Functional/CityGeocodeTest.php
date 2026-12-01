<?php

namespace App\Tests\Functional;

use App\Domain\Geography\Geocoder;
use App\Domain\Geography\GeocodingUnavailable;
use App\Domain\Geography\GeoPoint;
use App\Tests\Factory\UserFactory;
use App\Tests\Support\StubGeocoder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-27 : le bouton « Localiser » du formulaire Ville demande la position au serveur, qui répond en JSON.
 * Le Geocoder est remplacé par un faux : aucun test n'appelle Nominatim.
 */
final class CityGeocodeTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot(); // garde le faux Geocoder et la session d'une requête à l'autre
    }

    public function testLeFormulaireVilleAfficheLeBoutonLocaliser(): void
    {
        $this->loginAsAdmin();

        $crawler = $this->client->request('GET', '/admin/city/new');

        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name=City]');
        self::assertSame('city-geocode', $form->attr('data-controller'));
        self::assertSame('/admin/villes/localiser', $form->attr('data-city-geocode-url-value'));
        self::assertCount(1, $crawler->filter('button[type=button][data-action="city-geocode#locate"]'));
        self::assertSelectorTextContains('button[data-city-geocode-target=button]', 'Localiser');
        self::assertCount(1, $crawler->filter('[data-city-geocode-target=status][aria-live=polite]'));
        foreach (['name', 'latitude', 'longitude'] as $field) {
            self::assertCount(1, $crawler->filter(\sprintf('#City_%s[data-city-geocode-target=%s]', $field, $field)));
        }
    }

    public function testLAdministrateurRecoitLaPositionTrouvee(): void
    {
        $geocoder = $this->stubGeocoder(new GeoPoint('29.6974', '-9.7316', 'Tiznit, Souss-Massa, Maroc'));
        $token = $this->loginAsAdmin();

        $data = $this->locate('Tiznit', $token);

        self::assertResponseIsSuccessful();
        self::assertSame(['found' => true, 'latitude' => '29.697400', 'longitude' => '-9.731600', 'displayName' => 'Tiznit, Souss-Massa, Maroc'], $data);
        self::assertSame(['Tiznit'], $geocoder->queries);
    }

    public function testUneVilleIntrouvableDonneUnMessageEtLaSaisieManuelle(): void
    {
        $this->stubGeocoder(null);
        $token = $this->loginAsAdmin();

        $data = $this->locate('Nullepart', $token);

        self::assertResponseIsSuccessful();
        self::assertFalse($data['found']);
        self::assertSame('Aucune ville de ce nom trouvée au Maroc. Saisissez la position à la main.', $data['message']);
    }

    public function testUnServiceQuiNeRepondPasDonneUne503EtLaSaisieManuelle(): void
    {
        $this->stubGeocoder(new GeocodingUnavailable());
        $token = $this->loginAsAdmin();

        $data = $this->locate('Tiznit', $token);

        self::assertResponseStatusCodeSame(503);
        self::assertSame('Le service de localisation ne répond pas. Saisissez la position à la main.', $data['message']);
    }

    public function testUnNomVideOuTropLongEstRefuseSansAppelerLeService(): void
    {
        $geocoder = $this->stubGeocoder(null);
        $token = $this->loginAsAdmin();

        $this->locate('   ', $token);
        self::assertResponseStatusCodeSame(422);
        $this->locate(str_repeat('a', 101), $token);
        self::assertResponseStatusCodeSame(422);

        self::assertSame([], $geocoder->queries);
    }

    public function testUnAppelSansJetonCsrfValideEstRefuse(): void
    {
        $geocoder = $this->stubGeocoder(null);
        $this->loginAsAdmin();

        $this->locate('Tiznit', null);
        self::assertResponseStatusCodeSame(403);
        $this->locate('Tiznit', 'faux-jeton');
        self::assertResponseStatusCodeSame(403);

        self::assertSame([], $geocoder->queries);
    }

    public function testUnUtilisateurQuiNEstPasAdministrateurNeLocalisePas(): void
    {
        $geocoder = $this->stubGeocoder(null);
        $this->client->loginUser(UserFactory::createOne());

        $this->locate('Tiznit', 'peu-importe');

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $geocoder->queries);
    }

    /**
     * Connecte un administrateur et renvoie le jeton CSRF que la page du formulaire donne au contrôleur Stimulus.
     */
    private function loginAsAdmin(): string
    {
        $this->client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
        $crawler = $this->client->request('GET', '/admin/city/new');

        return (string) $crawler->filter('form[name=City]')->attr('data-city-geocode-token-value');
    }

    /**
     * @return array<string, mixed>
     */
    private function locate(string $name, ?string $token): array
    {
        $headers = ['HTTP_ACCEPT' => 'application/json'];
        if (null !== $token) {
            $headers['HTTP_X_CSRF_TOKEN'] = $token;
        }
        $this->client->request('GET', '/admin/villes/localiser', ['nom' => $name], [], $headers);

        /** @var array<string, mixed> $data */
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $data;
    }

    private function stubGeocoder(GeoPoint|GeocodingUnavailable|null $answer): StubGeocoder
    {
        $geocoder = new StubGeocoder($answer);
        self::getContainer()->set(Geocoder::class, $geocoder);

        return $geocoder;
    }
}
