<?php

namespace App\Scheduler;

use App\Domain\Trip\CompleteTrips;
use App\Scheduler\Message\CompleteFinishedTrips;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * US-23 : le worker du Scheduler clôt les trajets terminés, comme app:trips:complete.
 */
#[AsMessageHandler]
final readonly class CompleteFinishedTripsHandler
{
    public function __construct(private CompleteTrips $completeTrips)
    {
    }

    public function __invoke(CompleteFinishedTrips $message): int
    {
        return ($this->completeTrips)();
    }
}
