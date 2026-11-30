<?php

namespace App\Command;

use App\Demo\DemoLoader;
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

        $io->success(\sprintf('Données de démonstration chargées : %d ville(s) créée(s).', $cities));

        return Command::SUCCESS;
    }
}
