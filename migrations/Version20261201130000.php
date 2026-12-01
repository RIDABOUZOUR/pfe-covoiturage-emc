<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-11 : horaire annoncé de chaque étape, référence de la limite de 30 minutes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE trip_stop ADD planned_at DATETIME DEFAULT NULL');
        $this->addSql('UPDATE trip_stop SET planned_at = arrival_at');
        $this->addSql('ALTER TABLE trip_stop MODIFY planned_at DATETIME NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE trip_stop DROP planned_at');
    }
}
