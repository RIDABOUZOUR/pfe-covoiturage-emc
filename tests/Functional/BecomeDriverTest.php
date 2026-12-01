<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-03 : être conducteur et passager avec le même compte.
 */
final class BecomeDriverTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testAucunRoleNEstChoisiALInscriptionEtLeCompteEstPassager(): void
    {
        $crawler = $this->client->request('GET', '/inscription');
        self::assertCount(0, $crawler->filter('form [name*="role"]'), 'Le formulaire ne propose aucun rôle.');

        $this->client->submitForm('Créer mon compte', [
            'registration[email]' => 'amina@example.ma',
            'registration[plainPassword]' => 'motdepasse',
            'registration[firstName]' => 'Amina',
            'registration[lastName]' => 'Benali',
            'registration[phone]' => '0612345678',
        ]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('main', 'Vous êtes passager.');
        self::assertSelectorExists('header a:contains("Devenir conducteur")');
        self::assertSame(['ROLE_USER'], $this->reload('amina@example.ma')->getRoles());
    }

    public function testLePremierVehiculeFaitDuCompteUnConducteurQuiRestePassager(): void
    {
        $user = UserFactory::createOne(['email' => 'amina@example.ma']);
        $this->client->loginUser($user);

        $this->submitVehicle(['plate' => '12345 a 6']);

        self::assertResponseRedirects('/vehicules');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', 'Véhicule enregistré : vous êtes maintenant conducteur.');
        self::assertSelectorTextContains('header', 'Conducteur');
        $this->client->request('GET', '/');
        self::assertSelectorTextContains('main', 'Vous êtes passager et conducteur.');
        self::assertSame(['ROLE_USER'], $this->reload('amina@example.ma')->getRoles(), 'Aucun rôle n\'est ajouté.');
    }

    public function testUnSecondVehiculeNAnnoncePasDeNouveauStatut(): void
    {
        $user = UserFactory::createOne();
        VehicleFactory::createOne(['owner' => $user]);
        $this->client->loginUser($user);

        $this->submitVehicle();
        $this->client->followRedirect();

        self::assertSelectorTextSame('[role=status]', 'Véhicule enregistré.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSeats(): iterable
    {
        yield 'aucune place' => ['0'];
        yield 'neuf places' => ['9'];
    }

    #[DataProvider('invalidSeats')]
    public function testUnVehiculeOffreDe1A8PlacesPassagers(string $seats): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->submitVehicle(['seats' => $seats]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Un véhicule offre de 1 à 8 places passagers.');
    }

    public function testUneImmatriculationDejaEnregistreeEstRefusee(): void
    {
        VehicleFactory::createOne(['plate' => '12345-A-6']);
        $this->client->loginUser(UserFactory::createOne());

        $this->submitVehicle(['plate' => '12345 a 6']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Cette immatriculation est déjà enregistrée.');
    }

    public function testUnVisiteurEstInviteASeConnecter(): void
    {
        $this->client->request('GET', '/vehicules/nouveau');

        self::assertResponseRedirects('/connexion');
    }

    /**
     * @param array<string, string> $overrides
     */
    private function submitVehicle(array $overrides = []): void
    {
        $fields = array_merge([
            'brand' => 'Dacia',
            'model' => 'Logan',
            'color' => 'Gris',
            'plate' => '67890-B-1',
            'seats' => '4',
        ], $overrides);

        $this->client->request('GET', '/vehicules/nouveau');
        self::assertResponseIsSuccessful();

        $this->client->submitForm('Enregistrer le véhicule', array_combine(
            array_map(static fn (string $name): string => "vehicle[$name]", array_keys($fields)),
            $fields,
        ));
    }

    private function reload(string $email): User
    {
        $user = self::getContainer()->get(UserRepository::class)->findOneByEmail($email);
        self::assertNotNull($user);

        return $user;
    }
}
