<?php

namespace App\Command;

use App\Domain\Trip\CompleteTrips;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * US-23 : clôt à la main les trajets terminés. Le Scheduler fait la même chose toutes les 5 minutes.
 */
#[AsCommand(name: 'app:trips:complete', description: 'Clôt les trajets dont la dernière étape est passée, avec leurs réservations confirmées')]
final readonly class CompleteTripsCommand
{
    public function __construct(private CompleteTrips $completeTrips)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $count = ($this->completeTrips)();

        $io->success(match ($count) {
            0 => 'Aucun trajet à clore.',
            1 => '1 trajet clos.',
            default => \sprintf('%d trajets clos.', $count),
        });

        return Command::SUCCESS;
    }
}
