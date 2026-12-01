<?php

namespace App\Tests\Integration\Command;

use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-23 : app:trips:complete clôt à la main les trajets terminés ; relancée, elle ne trouve plus rien.
 */
final class CompleteTripsCommandTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testLaCommandeCloritLesTrajetsTerminesPuisNeTrouvePlusRien(): void
    {
        self::bootKernel();
        static::mockTime('2026-12-01 10:00:00+00:00');
        $cities = [CityFactory::createOne(), CityFactory::createOne()];
        TripFactory::new()->through($cities, new \DateTimeImmutable('2026-11-30 08:00:00+00:00'))->many(2)->create();
        TripFactory::new()->through($cities, new \DateTimeImmutable('2026-12-02 08:00:00+00:00'))->create();

        $tester = new CommandTester(new Application(self::$kernel)->find('app:trips:complete'));

        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('2 trajets clos.', $tester->getDisplay());

        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Aucun trajet à clore.', $tester->getDisplay());
    }
}
