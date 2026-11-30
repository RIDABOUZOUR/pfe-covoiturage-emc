<?php

namespace App\Tests\Functional;

use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-04 : ne pouvoir agir que sur ses propres données.
 */
final class AccessControlTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testUnVisiteurQuiOuvreUnEspaceReserveEstInviteASeConnecter(): void
    {
        $client = static::createClient();
        $client->request('GET', '/vehicules/nouveau');

        self::assertResponseRedirects('/connexion');
        $client->followRedirect();
        self::assertSelectorTextSame('[role=status]', 'Connectez-vous pour accéder à cette page.');
    }

    public function testApresLaConnexionLeVisiteurRetrouveLaPageDemandee(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'amina@example.ma']);
        $client->request('GET', '/vehicules/nouveau');
        $client->followRedirect();

        $client->submitForm('Se connecter', ['_username' => 'amina@example.ma', '_password' => UserFactory::PASSWORD]);

        self::assertResponseRedirects('/vehicules/nouveau');
    }

    public function testUnVisiteurQuiOuvreLeBackOfficeEstInviteASeConnecter(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin');

        self::assertResponseRedirects('/connexion');
    }

    public function testUnUtilisateurSansRoleAdministrateurNAccedePasAuBackOffice(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    public function testUnAdministrateurAccedeAuBackOffice(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));

        $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Tableau de bord');
    }

    public function testLeLienBackOfficeNApparaitQuePourLesAdministrateurs(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/');
        self::assertSelectorNotExists('header a[href="/admin"]');

        $client->loginUser(UserFactory::createOne(['roles' => ['ROLE_ADMIN']]));
        $client->request('GET', '/');
        self::assertSelectorExists('header a[href="/admin"]');
    }

    public function testLaPageAccesRefuseEstEnFrancais(): void
    {
        // Sans le mode debug, Symfony affiche le vrai template d'erreur au lieu de la page de débogage.
        $client = static::createClient(['debug' => false]);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
        self::assertSelectorTextSame('h1', 'Accès refusé');
    }
}
