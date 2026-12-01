<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201232121 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-30 : distance estimée à vol d\'oiseau quand OSRM est indisponible';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE trip ADD distance_estimated TINYINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE trip_segment ADD distance_estimated TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE trip DROP distance_estimated');
        $this->addSql('ALTER TABLE trip_segment DROP distance_estimated');
    }
}
