<?php

namespace App\Tests\Integration\Command;

use App\Demo\DemoCities;
use App\Demo\DemoTrips;
use App\Repository\CityRepository;
use App\Repository\TripRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Données de démonstration (niveau 1) : villes, conducteurs, véhicules et trajets, chargés sans doublon.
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
        $display = (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
        self::assertStringContainsString('0 ville(s), 0 conducteur(s) et 0 trajet(s) créé(s)', $display);
    }

    public function testLesTrajetsDeDemonstrationSontPubliesEtAVenir(): void
    {
        $tester = new CommandTester((new Application(self::bootKernel()))->find('app:demo:load'));

        $tester->execute([]);

        $expected = array_sum(array_map(static fn (array $driver): int => \count($driver['trips']), DemoTrips::drivers()));
        $trips = self::getContainer()->get(TripRepository::class)->findUpcomingPublished(new \DateTimeImmutable(), 100);
        self::assertCount($expected, $trips);
        self::assertContains('Agadir → Essaouira → Safi → Casablanca', array_map(static fn ($t): string => $t->getItinerary(), $trips));
        self::assertNotNull(self::getContainer()->get(UserRepository::class)->findOneByEmail('youssef.alaoui@example.test'));
    }
}
