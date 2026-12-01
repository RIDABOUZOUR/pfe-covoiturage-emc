<?php

namespace App\Tests\Concurrency;

use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use App\Tests\Factory\UserFactory;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Process\Process;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-18 : il reste 3 places et 10 personnes réservent en même temps. Exactement 3 sont confirmées, les
 * 7 autres reçoivent un refus clair.
 *
 * Ce sont de vrais processus PHP, chacun avec sa connexion MySQL : les données doivent être écrites pour
 * qu'ils les voient, d'où SkipDatabaseRollback. Les tables sont vidées après le test.
 */
#[SkipDatabaseRollback]
final class BookingConcurrencyTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private const PASSENGERS = 10;
    private const SEATS = 3;

    public function testDixReservationsSimultaneesPourTroisPlacesEnConfirmentExactementTrois(): void
    {
        self::bootKernel();
        $trip = TripFactory::new()
            ->through([CityFactory::createOne(), CityFactory::createOne(), CityFactory::createOne()], new \DateTimeImmutable('+2 days'))
            ->create(['totalSeats' => self::SEATS]);
        $passengers = UserFactory::createMany(self::PASSENGERS);

        $startAt = microtime(true) + 4; // le temps que les 10 kernels démarrent
        $processes = array_map(static fn ($passenger): Process => new Process([
            \PHP_BINARY, 'tests/Support/book_concurrently.php', (string) $trip->getId(), (string) $passenger->getId(), (string) $startAt,
        ], \dirname(__DIR__, 2), timeout: 60), $passengers);
        array_walk($processes, static fn (Process $process) => $process->start());
        $outcomes = array_map(static function (Process $process): string {
            $process->wait();

            return trim($process->getOutput().$process->getErrorOutput());
        }, $processes);

        sort($outcomes);
        self::assertSame(
            [...array_fill(0, self::SEATS, 'confirmed'), ...array_fill(0, self::PASSENGERS - self::SEATS, 'refused')],
            $outcomes,
        );
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        self::assertSame(self::SEATS, (int) $connection->fetchOne('SELECT COUNT(*) FROM booking WHERE trip_id = ?', [$trip->getId()]));
        self::assertSame(
            [self::SEATS, self::SEATS],
            array_map(intval(...), $connection->fetchFirstColumn('SELECT seats_booked FROM trip_segment WHERE trip_id = ? ORDER BY position', [$trip->getId()])),
        );
    }

    protected function tearDown(): void
    {
        // Rien n'a été annulé par DAMA : on vide les tables pour que les tests suivants partent d'une base vide.
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($connection->createSchemaManager()->listTableNames() as $table) {
            if ('doctrine_migration_versions' !== $table) {
                $connection->executeStatement(\sprintf('TRUNCATE TABLE `%s`', $table));
            }
        }
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');

        parent::tearDown();
    }
}
