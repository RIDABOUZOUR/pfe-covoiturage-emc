<?php

namespace App\Tests\Integration\Command;

use App\Demo\DemoCities;
use App\Repository\CityRepository;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Données de démonstration (niveau 1) : les villes, chargées sans doublon.
 */
final class LoadDemoDataCommandTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLaCommandeChargeLesVillesEtPeutEtreRelanceeSansDoublon(): void
    {
        $tester = new CommandTester((new Application(self::bootKernel()))->find('app:demo:load'));

        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();

        self::assertSame(\count(DemoCities::all()), self::getContainer()->get(CityRepository::class)->count());
        self::assertStringContainsString('0 ville(s) créée(s)', $tester->getDisplay());
    }
}
