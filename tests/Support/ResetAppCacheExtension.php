<?php

namespace App\Tests\Support;

use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Vide le cache applicatif de test (cache.app) avant chaque test, sans démarrer le noyau.
 *
 * Ce cache est un cache fichier qui survit aux requêtes et aux exécutions : il contient notamment les
 * compteurs de login_throttling. Sans ce nettoyage, les échecs de connexion d'un test bloqueraient
 * les connexions des tests suivants.
 *
 * Emplacement : APP_SHARE_DIR (var/share) / test / pools / app (Symfony 7.4).
 */
final class ResetAppCacheExtension implements Extension
{
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $directory = \dirname(__DIR__, 2).'/var/share/test/pools/app';

        $facade->registerSubscriber(new class($directory) implements PreparationStartedSubscriber {
            public function __construct(private readonly string $directory)
            {
            }

            public function notify(PreparationStarted $event): void
            {
                (new Filesystem())->remove($this->directory);
            }
        });
    }
}
