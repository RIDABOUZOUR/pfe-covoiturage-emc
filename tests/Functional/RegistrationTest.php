<?php

namespace App\Tests\Functional;

use App\Repository\UserRepository;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-01 : créer un compte depuis le formulaire /inscription.
 */
final class RegistrationTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testApresLInscriptionJeSuisConnecteEtRedirigeVersLAccueil(): void
    {
        $this->submit(['email' => 'amina@example.ma']);

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Connecté en tant que Amina Benali');
        self::assertNotNull(self::getContainer()->get(UserRepository::class)->findOneByEmail('amina@example.ma'));
    }

    public function testUnEmailDejaUtiliseAfficheUnMessageClair(): void
    {
        UserFactory::createOne(['email' => 'amina@example.ma']);

        $this->submit(['email' => 'AMINA@example.ma']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Un compte existe déjà avec cet email.');
    }

    public function testUnMotDePasseDeMoinsDe8CaracteresEstRefuse(): void
    {
        $this->submit(['plainPassword' => '1234567']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le mot de passe doit contenir au moins 8 caractères.');
        self::assertSame(0, self::getContainer()->get(UserRepository::class)->count());
    }

    public function testUnTelephoneQuiNEstPasUnMobileMarocainEstRefuse(): void
    {
        $this->submit(['phone' => '0522123456']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Saisissez un numéro de mobile marocain');
    }

    /**
     * @param array<string, string> $overrides
     */
    private function submit(array $overrides = []): void
    {
        $fields = array_merge([
            'email' => 'amina@example.ma',
            'plainPassword' => 'motdepasse',
            'firstName' => 'Amina',
            'lastName' => 'Benali',
            'phone' => '06 12 34 56 78',
        ], $overrides);

        $this->client->request('GET', '/inscription');
        self::assertResponseIsSuccessful();

        $this->client->submitForm('Créer mon compte', array_combine(
            array_map(static fn (string $name): string => "registration[$name]", array_keys($fields)),
            $fields,
        ));
    }
}
