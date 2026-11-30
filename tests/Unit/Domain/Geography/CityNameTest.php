<?php

namespace App\Tests\Unit\Domain\Geography;

use App\Domain\Geography\CityName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * US-05 : deux villes ne peuvent pas avoir le même nom, à la casse et aux accents près.
 */
final class CityNameTest extends TestCase
{
    public function testLeNomEstDebarrasseDesEspacesSuperflus(): void
    {
        self::assertSame('Béni Mellal', CityName::normalize('  Béni   Mellal '));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function slugs(): iterable
    {
        yield 'accents' => ['Fès', 'fes'];
        yield 'majuscules accentuées' => ['FÈS', 'fes'];
        yield 'espaces' => ['  Béni   Mellal ', 'beni-mellal'];
        yield 'nom composé' => ['El Jadida', 'el-jadida'];
    }

    #[DataProvider('slugs')]
    public function testLeSlugIgnoreCasseAccentsEtEspaces(string $name, string $expected): void
    {
        self::assertSame($expected, CityName::slug($name));
    }
}
