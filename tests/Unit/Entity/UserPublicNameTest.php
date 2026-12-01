<?php

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * US-14 : les autres membres voient le prénom et l'initiale du nom, jamais l'email ni le téléphone.
 */
final class UserPublicNameTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function names(): iterable
    {
        yield 'nom simple' => ['Youssef', 'Alaoui', 'Youssef A.'];
        yield 'nom composé' => ['Salma', 'El Amrani', 'Salma E.'];
        yield 'initiale accentuée en minuscule' => ['Karim', 'élouardi', 'Karim É.'];
    }

    #[DataProvider('names')]
    public function testLeNomPublicEstLePrenomEtLInitialeDuNom(string $firstName, string $lastName, string $expected): void
    {
        $user = new User('membre@example.test', 'hash', $firstName, $lastName, '+212600000001', new \DateTimeImmutable());

        self::assertSame($expected, $user->getPublicName());
    }
}
