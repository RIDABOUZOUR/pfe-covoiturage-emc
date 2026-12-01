<?php

namespace App\Scheduler;

use App\Scheduler\Message\CompleteFinishedTrips;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Tâches récurrentes, consommées par le worker : php bin/console messenger:consume scheduler_default.
 *
 * - US-23 : clore les trajets terminés, toutes les 5 minutes.
 *
 * L'état est gardé en cache : un worker redémarré n'exécute que la dernière exécution manquée, pas toutes.
 */
#[AsSchedule]
final readonly class MainSchedule implements ScheduleProviderInterface
{
    public const COMPLETE_TRIPS_EVERY = '5 minutes';

    public function __construct(private CacheInterface $cache)
    {
    }

    public function getSchedule(): Schedule
    {
        return new Schedule()
            ->stateful($this->cache)
            ->processOnlyLastMissedRun(true)
            ->add(RecurringMessage::every(self::COMPLETE_TRIPS_EVERY, new CompleteFinishedTrips()));
    }
}
