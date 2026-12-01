<?php

namespace App\Command;

use App\Domain\Trip\ComputeMissingRoutes;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * US-29 : calcule à la main l'itinéraire des trajets publiés qui n'en ont pas (démonstration) ;
 * US-30 : et remplace les distances estimées pendant une panne d'OSRM.
 * Jamais lancée automatiquement : chaque tronçon jamais vu est une demande au serveur OSRM public.
 */
#[AsCommand(name: 'app:trips:route', description: 'Calcule la distance, la durée et le tracé des trajets publiés qui n\'en ont pas ou dont la distance est estimée')]
final readonly class ComputeTripRoutesCommand
{
    public function __construct(private ComputeMissingRoutes $computeMissingRoutes)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Affiche les trajets concernés sans rien calculer')] bool $dryRun = false,
        #[Option(description: 'Nombre maximal de trajets traités')] int $limit = 100,
    ): int {
        $report = ($this->computeMissingRoutes)(max(1, $limit), $dryRun);
        $count = \count($report->itineraries);
        if (0 === $count) {
            $io->success('Tous les trajets publiés ont déjà leur itinéraire.');

            return Command::SUCCESS;
        }

        if ($dryRun) {
            $io->listing(array_map(static fn (int $id, string $route): string => \sprintf('#%d %s', $id, $route), array_keys($report->itineraries), $report->itineraries));
            $io->note(\sprintf('%d trajet(s) sans itinéraire. Rien n\'a été calculé (--dry-run).', $count));

            return Command::SUCCESS;
        }

        foreach ($report->estimated as $id) {
            $io->warning(\sprintf('#%d %s : OSRM indisponible, distance estimée à vol d\'oiseau. Relancez la commande plus tard.', $id, $report->itineraries[$id]));
        }
        foreach ($report->failed as $id) {
            $io->warning(\sprintf('#%d %s : itinéraire toujours indisponible (OSRM en panne ou ville sans position).', $id, $report->itineraries[$id]));
        }
        $io->success(\sprintf('%d trajet(s) : %d calculé(s), %d estimé(s), %d sans itinéraire, %d modifié(s) entre-temps.', $count, \count($report->computed), \count($report->estimated), \count($report->failed), \count($report->skipped)));

        return [] === $report->failed && [] === $report->estimated ? Command::SUCCESS : Command::FAILURE;
    }
}
