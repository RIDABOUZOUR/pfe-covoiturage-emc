<?php

namespace App\Tests\Functional;

use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-02 : se connecter et se déconnecter.
 */
final class LoginTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const NEUTRAL_ERROR = 'Email ou mot de passe incorrect.';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // Les compteurs de login_throttling sont dans un cache fichier : chaque test repart de zéro.
        self::getContainer()->get('cache.rate_limiter')->clear();
        UserFactory::createOne(['email' => 'amina@example.ma', 'firstName' => 'Amina']);
    }

    public function testUneConnexionValideRedirigeVersLAccueilConnecte(): void
    {
        $this->login('amina@example.ma', UserFactory::PASSWORD);

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('header', 'Amina');
        self::assertSelectorExists('header button:contains("Se déconnecter")');
    }

    public function testUnMauvaisMotDePasseAfficheUnMessageNeutre(): void
    {
        $this->login('amina@example.ma', 'mauvais-mot-de-passe');

        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        self::assertSelectorTextSame('[role=alert]', self::NEUTRAL_ERROR);
    }

    public function testUnEmailInconnuAfficheExactementLeMemeMessage(): void
    {
        $this->login('inconnu@example.ma', UserFactory::PASSWORD);

        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        self::assertSelectorTextSame('[role=alert]', self::NEUTRAL_ERROR);
    }

    public function testLEmailPeutEtreSaisiEnMajuscules(): void
    {
        $this->login('AMINA@Example.ma', UserFactory::PASSWORD);

        self::assertResponseRedirects('/');
        $this->assertLoggedIn();
    }

    public function testResterConnecteGardeLUtilisateurConnecteApresLaFinDeLaSession(): void
    {
        $this->login('amina@example.ma', UserFactory::PASSWORD, rememberMe: true);

        $cookie = $this->client->getCookieJar()->get('REMEMBERME');
        self::assertNotNull($cookie, 'Le cookie REMEMBERME doit être posé.');
        $lifetime = (int) $cookie->getExpiresTime() - time();
        self::assertEqualsWithDelta(30 * 24 * 3600, $lifetime, 60, 'Le cookie doit durer 30 jours.');

        $this->expireSession();
        $this->assertLoggedIn();
    }

    public function testSansResterConnecteLaFinDeLaSessionDeconnecte(): void
    {
        $this->login('amina@example.ma', UserFactory::PASSWORD);

        self::assertNull($this->client->getCookieJar()->get('REMEMBERME'));

        $this->expireSession();
        $this->assertLoggedOut();
    }

    public function testLaDeconnexionRameneALAccueilEtEffaceResterConnecte(): void
    {
        $this->login('amina@example.ma', UserFactory::PASSWORD, rememberMe: true);
        $this->client->followRedirect();

        $this->client->submitForm('Se déconnecter');

        self::assertResponseRedirects('/');
        self::assertNull($this->client->getCookieJar()->get('REMEMBERME'));
        $this->assertLoggedOut();
    }

    public function testApres5EchecsLaConnexionEstBloqueeMemeAvecLeBonMotDePasse(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->login('amina@example.ma', 'mauvais-mot-de-passe');
        }

        $this->login('amina@example.ma', UserFactory::PASSWORD);

        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=alert]', 'Plusieurs tentatives de connexion ont échoué');
    }

    private function login(string $email, string $password, bool $rememberMe = false): void
    {
        $crawler = $this->client->request('GET', '/connexion');
        $form = $crawler->selectButton('Se connecter')->form([
            '_username' => $email,
            '_password' => $password,
        ]);
        $rememberMeField = $form['_remember_me'];
        self::assertInstanceOf(ChoiceFormField::class, $rememberMeField);
        if ($rememberMe) {
            $rememberMeField->tick();
        }

        $this->client->submit($form);
    }

    /** Simule la fermeture du navigateur : seul le cookie REMEMBERME survit. */
    private function expireSession(): void
    {
        $jar = $this->client->getCookieJar();
        foreach ($jar->all() as $cookie) {
            if ('REMEMBERME' !== $cookie->getName()) {
                $jar->expire($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }
    }

    private function assertLoggedIn(): void
    {
        $this->client->request('GET', '/');
        self::assertSelectorExists('header button:contains("Se déconnecter")');
    }

    private function assertLoggedOut(): void
    {
        $this->client->request('GET', '/');
        self::assertSelectorExists('header a[href="/connexion"]');
        self::assertSelectorNotExists('header button:contains("Se déconnecter")');
    }
}
