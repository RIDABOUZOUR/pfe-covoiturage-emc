<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Entity\Vehicle;
use App\Repository\VehicleRepository;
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
 * US-07 : je ne vois, ne modifie et ne supprime que mes propres véhicules.
 */
final class MyVehiclesTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private User $amina;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->amina = UserFactory::createOne(['email' => 'amina@example.ma']);
        $this->client->loginUser($this->amina);
    }

    public function testLaListeNeMontreQueMesVehicules(): void
    {
        VehicleFactory::createOne(['owner' => $this->amina, 'plate' => '11111-A-1']);
        VehicleFactory::createOne(['plate' => '22222-B-2']);

        $this->client->request('GET', '/vehicules');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main table', '11111-A-1');
        self::assertSelectorTextNotContains('main', '22222-B-2');
    }

    public function testLeLienMesVehiculesApparaitPourUnConducteur(): void
    {
        VehicleFactory::createOne(['owner' => $this->amina]);

        $this->client->request('GET', '/');

        self::assertSelectorExists('header a[href="/vehicules"]');
    }

    public function testJeModifieMonVehiculeEtLImmatriculationEstNormalisee(): void
    {
        $vehicle = VehicleFactory::createOne(['owner' => $this->amina, 'plate' => '67890-B-1']);

        $this->submitEdit($vehicle, ['plate' => '11111 c 2', 'color' => 'Bleu']);

        self::assertResponseRedirects('/vehicules');
        $this->client->followRedirect();
        self::assertSelectorTextSame('[role=status]', 'Véhicule modifié.');
        $reloaded = $this->reload($vehicle->getId());
        self::assertNotNull($reloaded);
        self::assertSame('11111-C-2', $reloaded->getPlate());
        self::assertSame('Bleu', $reloaded->getColor());
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidEdits(): iterable
    {
        yield 'immatriculation déjà prise' => [['plate' => '12345 a 6'], 'Cette immatriculation est déjà enregistrée.'];
        yield 'neuf places' => [['seats' => '9'], 'Un véhicule offre de 1 à 8 places passagers.'];
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('invalidEdits')]
    public function testUneModificationInvalideEstRefusee(array $fields, string $message): void
    {
        VehicleFactory::createOne(['plate' => '12345-A-6']);
        $vehicle = VehicleFactory::createOne(['owner' => $this->amina, 'plate' => '67890-B-1']);

        $this->submitEdit($vehicle, $fields);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', $message);
        self::assertSame('67890-B-1', $this->reload($vehicle->getId())?->getPlate());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function othersVehicleActions(): iterable
    {
        yield 'voir la modification' => ['GET', '/vehicules/%d/modifier'];
        yield 'modifier' => ['POST', '/vehicules/%d/modifier'];
        yield 'supprimer' => ['POST', '/vehicules/%d/supprimer'];
    }

    #[DataProvider('othersVehicleActions')]
    public function testJeNAgisPasSurLeVehiculeDUnAutre(string $method, string $url): void
    {
        $vehicle = VehicleFactory::createOne(['plate' => '22222-B-2']);

        $this->client->request($method, \sprintf($url, $vehicle->getId()));

        self::assertResponseStatusCodeSame(403);
        self::assertSame('22222-B-2', $this->reload($vehicle->getId())?->getPlate());
    }

    public function testJeSupprimeUnDeMesVehicules(): void
    {
        VehicleFactory::createOne(['owner' => $this->amina, 'plate' => '11111-A-1']);
        $vehicle = VehicleFactory::createOne(['owner' => $this->amina, 'plate' => '22222-B-2']);

        $this->clickDelete($vehicle);

        self::assertResponseRedirects('/vehicules');
        $this->client->followRedirect();
        self::assertSelectorTextSame('[role=status]', 'Véhicule supprimé.');
        self::assertSelectorTextNotContains('main', '22222-B-2');
        self::assertNull($this->reload($vehicle->getId()));
    }

    public function testSupprimerMonDernierVehiculeMeRendSimplePassager(): void
    {
        $vehicle = VehicleFactory::createOne(['owner' => $this->amina]);

        $this->clickDelete($vehicle);
        $this->client->followRedirect();

        self::assertSelectorTextSame('[role=status]', 'Véhicule supprimé : vous n\'êtes plus conducteur.');
        self::assertSelectorExists('header a:contains("Devenir conducteur")');
    }

    public function testUnVehiculeQuiAServiEstArchiveEtNEstPlusModifiable(): void
    {
        VehicleFactory::createOne(['owner' => $this->amina, 'plate' => '11111-A-1']);
        $vehicle = VehicleFactory::createOne(['owner' => $this->amina, 'plate' => '22222-B-2']);
        TripFactory::new()
            ->through([CityFactory::createOne(), CityFactory::createOne()], new \DateTimeImmutable('-5 days'))
            ->create(['vehicle' => $vehicle]);

        $this->clickDelete($vehicle);
        $this->client->followRedirect();

        self::assertSelectorTextSame('[role=status]', 'Véhicule supprimé.');
        self::assertSelectorTextNotContains('main', '22222-B-2');
        self::assertNotNull($this->reload($vehicle->getId()), 'Le véhicule reste lié à son trajet passé.');

        $this->client->request('GET', \sprintf('/vehicules/%d/modifier', $vehicle->getId()));
        self::assertResponseStatusCodeSame(403);
    }

    public function testUneSuppressionSansJetonValideEstRefusee(): void
    {
        $vehicle = VehicleFactory::createOne(['owner' => $this->amina]);

        $this->client->request('POST', \sprintf('/vehicules/%d/supprimer', $vehicle->getId()), ['_token' => 'faux']);

        self::assertResponseRedirects('/vehicules');
        self::assertNotNull($this->reload($vehicle->getId()));
    }

    public function testUnVisiteurEstInviteASeConnecter(): void
    {
        $this->client->getCookieJar()->clear(); // oublie la session ouverte par loginUser()

        $this->client->request('GET', '/vehicules');

        self::assertResponseRedirects('/connexion');
    }

    /**
     * @param array<string, string> $fields
     */
    private function submitEdit(Vehicle $vehicle, array $fields): void
    {
        $this->client->request('GET', \sprintf('/vehicules/%d/modifier', $vehicle->getId()));
        self::assertResponseIsSuccessful();

        $this->client->submitForm('Enregistrer les modifications', array_combine(
            array_map(static fn (string $name): string => "vehicle[$name]", array_keys($fields)),
            $fields,
        ));
    }

    private function clickDelete(Vehicle $vehicle): void
    {
        $crawler = $this->client->request('GET', '/vehicules');
        $form = $crawler->filter(\sprintf('tr[data-vehicle="%d"]', $vehicle->getId()))->selectButton('Supprimer')->form();
        $this->client->submit($form);
    }

    private function reload(?int $id): ?Vehicle
    {
        self::getContainer()->get('doctrine')->getManager()->clear();

        return self::getContainer()->get(VehicleRepository::class)->find($id);
    }
}
