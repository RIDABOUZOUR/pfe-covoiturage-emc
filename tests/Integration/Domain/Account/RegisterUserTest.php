<?php

namespace App\Tests\Integration\Domain\Account;

use App\Domain\Account\EmailAlreadyUsed;
use App\Domain\Account\RegisterUser;
use App\Domain\Account\RegistrationData;
use App\Entity\User;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-01 : règles appliquées par le service d'inscription.
 */
final class RegisterUserTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testLeMotDePasseEstHacheEtJamaisStockeEnClair(): void
    {
        $user = $this->register(plainPassword: 'secret-123');

        self::assertNotSame('secret-123', $user->getPassword());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'secret-123'));
    }

    public function testLEmailEstEnregistreEnMinusculesSansEspaces(): void
    {
        $user = $this->register(email: '  Amina.Benali@Example.MA ');

        self::assertSame('amina.benali@example.ma', $user->getEmail());
    }

    public function testLeTelephoneEstEnregistreAuFormatE164(): void
    {
        $user = $this->register(phone: '06 12 34 56 78');

        self::assertSame('+212612345678', $user->getPhone());
    }

    public function testLaDateDeCreationVientDeLHorlogeEtEstEnUtc(): void
    {
        // Décalage fixe : l'heure légale marocaine change (tzdata), le test ne doit pas en dépendre.
        self::mockTime(new \DateTimeImmutable('2026-11-30 11:00:00', new \DateTimeZone('+01:00')));

        $user = $this->register();

        self::assertSame('2026-11-30 10:00:00 UTC', $user->getCreatedAt()->format('Y-m-d H:i:s T'));
    }

    public function testUnEmailDejaUtiliseEstRefuseQuelleQueSoitLaCasse(): void
    {
        UserFactory::createOne(['email' => 'amina@example.ma']);

        $this->expectException(EmailAlreadyUsed::class);
        $this->register(email: 'Amina@Example.ma');
    }

    private function register(
        string $email = 'amina@example.ma',
        string $plainPassword = 'motdepasse',
        string $phone = '0612345678',
    ): User {
        $data = new RegistrationData();
        $data->email = $email;
        $data->plainPassword = $plainPassword;
        $data->firstName = 'Amina';
        $data->lastName = 'Benali';
        $data->phone = $phone;

        return self::getContainer()->get(RegisterUser::class)($data);
    }
}
