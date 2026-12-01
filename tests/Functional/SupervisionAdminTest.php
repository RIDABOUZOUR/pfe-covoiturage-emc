<?php

namespace App\Tests\Functional;

use App\Domain\Fleet\VehicleUsage;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Repository\UserRepository;
use App\Repository\VehicleRepository;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\VehicleFactory;
use App\Tests\Support\StubVehicleUsage;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-06 : l'administrateur consulte et corrige les comptes et les véhicules.
 * US-07 : il supprime un véhicule avec les mêmes règles que son propriétaire.
 */
final class SupervisionAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private User $admin;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->admin = UserFactory::createOne(['email' => 'admin@example.ma', 'roles' => ['ROLE_ADMIN']]);
        $this->client->loginUser($this->admin);
    }

    public function testLaListeDesUtilisateursSeRecherche(): void
    {
        UserFactory::createOne(['email' => 'amina@example.ma', 'lastName' => 'Benali']);
        UserFactory::createOne(['email' => 'karim@example.ma', 'lastName' => 'Tazi']);

        $this->client->request('GET', '/admin/user', ['query' => 'benali']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'amina@example.ma');
        self::assertSelectorTextNotContains('table', 'karim@example.ma');
    }

    public function testLaListeDesUtilisateursEstPaginee(): void
    {
        UserFactory::createMany(25);

        $crawler = $this->client->request('GET', '/admin/user');

        self::assertCount(20, $crawler->filter('table tbody tr'));
        self::assertSelectorExists('.pagination');
    }

    public function testLAdministrateurCorrigeLeNomEtLeTelephone(): void
    {
        $user = UserFactory::createOne(['email' => 'amina@example.ma']);

        $this->submitEdit('user', $user->getId(), 'User', ['lastName' => 'Benali-Tazi', 'phone' => '07 11 22 33 44']);

        self::assertResponseRedirects();
        $user = $this->reloadUser('amina@example.ma');
        self::assertSame('Benali-Tazi', $user->getLastName());
        self::assertSame('+212711223344', $user->getPhone());
    }

    public function testLAdministrateurDonneLeRoleAdministrateur(): void
    {
        $user = UserFactory::createOne(['email' => 'amina@example.ma']);

        $this->submitEdit('user', $user->getId(), 'User', ['admin' => '1']);

        self::assertTrue($this->reloadUser('amina@example.ma')->isAdmin());
    }

    public function testLAdministrateurNePeutPasSeRetirerSonPropreRole(): void
    {
        $this->submitEdit('user', $this->admin->getId(), 'User', ['admin' => null]);

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Vous ne pouvez pas retirer votre propre rôle d\'administrateur');
        self::assertTrue($this->reloadUser('admin@example.ma')->isAdmin());
    }

    public function testUnEmailDejaPrisEstRefuseAvecUnMessageClair(): void
    {
        UserFactory::createOne(['email' => 'amina@example.ma']);
        $user = UserFactory::createOne(['email' => 'karim@example.ma']);

        $this->submitEdit('user', $user->getId(), 'User', ['email' => 'AMINA@example.ma']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name=User]', 'Un compte existe déjà avec cet email.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function forbiddenUserActions(): iterable
    {
        yield 'création' => ['GET'];
        yield 'suppression' => ['POST'];
    }

    #[DataProvider('forbiddenUserActions')]
    public function testOnNeCreeNiNeSupprimeDeCompte(string $method): void
    {
        $user = UserFactory::createOne();

        $this->client->request($method, 'GET' === $method ? '/admin/user/new' : \sprintf('/admin/user/%d/delete', $user->getId()));

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull(self::getContainer()->get(UserRepository::class)->find($user->getId()));
    }

    public function testLAdministrateurCorrigeLImmatriculationDUnVehicule(): void
    {
        $vehicle = VehicleFactory::createOne(['plate' => '67890-B-1']);

        $this->submitEdit('vehicle', $vehicle->getId(), 'Vehicle', ['plate' => '11111 c 2']);

        self::assertResponseRedirects();
        self::assertSame('11111-C-2', $this->reloadVehicle($vehicle->getId())->getPlate());
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidVehicleCorrections(): iterable
    {
        yield 'immatriculation déjà prise' => [['plate' => '12345 a 6'], 'Cette immatriculation est déjà enregistrée.'];
        yield 'neuf places' => [['seats' => '9'], 'Un véhicule offre de 1 à 8 places passagers.'];
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('invalidVehicleCorrections')]
    public function testUneCorrectionInvalideDeVehiculeEstRefusee(array $fields, string $message): void
    {
        VehicleFactory::createOne(['plate' => '12345-A-6']);
        $vehicle = VehicleFactory::createOne(['plate' => '67890-B-1']);

        $this->submitEdit('vehicle', $vehicle->getId(), 'Vehicle', $fields);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name=Vehicle]', $message);
    }

    public function testLeProprietaireDUnVehiculeNEstPasModifiable(): void
    {
        $owner = UserFactory::createOne();
        $vehicle = VehicleFactory::createOne(['owner' => $owner]);

        $crawler = $this->client->request('GET', \sprintf('/admin/vehicle/%d/edit', $vehicle->getId()));

        self::assertSame('disabled', $crawler->filter('[name="Vehicle[owner]"]')->attr('disabled'));
    }

    public function testLaListeDesVehiculesSeFiltreParProprietaire(): void
    {
        $amina = UserFactory::createOne();
        VehicleFactory::createOne(['owner' => $amina, 'plate' => '11111-A-1']);
        VehicleFactory::createOne(['plate' => '22222-B-2']);

        $this->client->request('GET', '/admin/vehicle', ['filters' => ['owner' => ['comparison' => '=', 'value' => $amina->getId()]]]);

        self::assertSelectorTextContains('table', '11111-A-1');
        self::assertSelectorTextNotContains('table', '22222-B-2');
    }

    public function testLeFiltreParProprietaireSAffiche(): void
    {
        UserFactory::createOne(['firstName' => 'Amina', 'lastName' => 'Benali', 'email' => 'amina@example.ma']);

        $this->client->request('GET', '/admin/vehicle/render-filters');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Amina Benali (amina@example.ma)');
    }

    public function testLAdministrateurSupprimeUnVehicule(): void
    {
        $vehicle = VehicleFactory::createOne(['plate' => '67890-B-1']);
        $id = $vehicle->getId();

        $this->deleteVehicle($id);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Le véhicule 67890-B-1 a été supprimé.');
        self::getContainer()->get('doctrine')->getManager()->clear();
        self::assertNull(self::getContainer()->get(VehicleRepository::class)->find($id));
    }

    public function testLAdministrateurNeSupprimePasUnVehiculePrevuPourUnTrajetAVenir(): void
    {
        $vehicle = VehicleFactory::createOne();
        $this->client->disableReboot(); // garde le garde-fou simulé d'une requête à l'autre
        self::getContainer()->set(VehicleUsage::class, new StubVehicleUsage(offeredSeats: 3));

        $this->deleteVehicle($vehicle->getId());
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', 'Ce véhicule est prévu pour un trajet à venir : il ne peut pas être supprimé.');
        $this->reloadVehicle($vehicle->getId()); // échoue si le véhicule a disparu
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function supervisionPages(): iterable
    {
        yield 'utilisateurs' => ['/admin/user'];
        yield 'véhicules' => ['/admin/vehicle'];
    }

    #[DataProvider('supervisionPages')]
    public function testUnNonAdministrateurNAccedePasALaSupervision(string $url): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', $url);

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * Les boutons d'EasyAdmin sont hors du <form> : on poste ses valeurs avec celle du bouton d'enregistrement.
     * Une valeur null retire le champ, comme une case décochée.
     *
     * @param array<string, string|null> $fields
     */
    private function submitEdit(string $crud, ?int $id, string $formName, array $fields): void
    {
        $crawler = $this->client->request('GET', \sprintf('/admin/%s/%d/edit', $crud, $id));
        $form = $crawler->filter(\sprintf('form[name=%s]', $formName))->form();

        $values = $form->getPhpValues();
        foreach ($fields as $name => $value) {
            if (null === $value) {
                unset($values[$formName][$name]);
            } else {
                $values[$formName][$name] = $value;
            }
        }
        $values['ea'] = ['newForm' => ['btn' => 'saveAndReturn']];

        $this->client->request('POST', $form->getUri(), $values);
    }

    private function deleteVehicle(?int $id): void
    {
        $crawler = $this->client->request('GET', '/admin/vehicle');
        $token = $crawler->filter('#action-confirmation-form input[name=token]')->attr('value');

        $this->client->request('POST', \sprintf('/admin/vehicle/%d/delete', $id), ['token' => $token]);
    }

    private function reloadUser(string $email): User
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
        $user = self::getContainer()->get(UserRepository::class)->findOneByEmail($email);
        self::assertNotNull($user);

        return $user;
    }

    private function reloadVehicle(?int $id): Vehicle
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
        $vehicle = self::getContainer()->get(VehicleRepository::class)->find($id);
        self::assertNotNull($vehicle);

        return $vehicle;
    }
}
