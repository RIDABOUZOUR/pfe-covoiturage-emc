<?php

namespace App\Command;

use App\Demo\DemoLoader;
use App\Demo\DemoTrips;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:demo:load', description: 'Charge les données de démonstration (sans doublon, peut être relancée)')]
final readonly class LoadDemoDataCommand
{
    public function __construct(private DemoLoader $loader)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $cities = $this->loader->loadCities();
        $created = $this->loader->loadDriversAndTrips();
        $passengers = $this->loader->loadPassengers();
        $bookings = $this->loader->loadBookings();

        $io->success(\sprintf(
            'Données de démonstration chargées : %d ville(s), %d conducteur(s) et %d trajet(s) créé(s), %d passager(s), %d réservation(s).',
            $cities,
            $created['drivers'],
            $created['trips'],
            $passengers,
            $bookings,
        ));
        $io->note(\sprintf('Comptes de démonstration : *@example.test, mot de passe « %s ».', DemoTrips::PASSWORD));

        return Command::SUCCESS;
    }
}
