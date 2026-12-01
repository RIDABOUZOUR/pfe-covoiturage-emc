<?php

namespace App\Tests\Integration\Scheduler;

use App\Domain\Trip\TripStatus;
use App\Entity\Trip;
use App\Scheduler\MainSchedule;
use App\Scheduler\Message\CompleteFinishedTrips;
use App\Tests\Factory\CityFactory;
use App\Tests\Factory\TripFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * US-23 : le Scheduler demande la clôture des trajets terminés toutes les 5 minutes, et le message clôt bien.
 */
final class MainScheduleTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testLaClotureEstPlanifieeToutesLesCinqMinutes(): void
    {
        self::bootKernel();

        $messages = self::getContainer()->get(MainSchedule::class)->getSchedule()->getRecurringMessages();

        self::assertCount(1, $messages);
        $trigger = $messages[0]->getTrigger();
        self::assertSame('every 5 minutes', (string) $trigger);
        $sent = iterator_to_array($messages[0]->getMessages(new MessageContext('default', 'id', $trigger, new \DateTimeImmutable())));
        self::assertInstanceOf(CompleteFinishedTrips::class, $sent[0]);
    }

    public function testLeMessageClotLesTrajetsTermines(): void
    {
        self::bootKernel();
        static::mockTime('2026-12-01 10:00:00+00:00');
        $trip = TripFactory::new()
            ->through([CityFactory::createOne(), CityFactory::createOne()], new \DateTimeImmutable('2026-11-30 08:00:00+00:00'))
            ->create();

        self::getContainer()->get(MessageBusInterface::class)->dispatch(new CompleteFinishedTrips());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        self::assertSame(TripStatus::Completed, $entityManager->find(Trip::class, $trip->getId())?->getStatus());
    }
}
