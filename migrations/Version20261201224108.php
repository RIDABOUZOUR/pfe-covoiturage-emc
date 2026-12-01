<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201224108 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-28 : itinéraires OSRM conservés, un par paire de points dans l\'ordre';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE route_cache (id BIGINT AUTO_INCREMENT NOT NULL, key_hash CHAR(64) NOT NULL, distance_m INT DEFAULT NULL, duration_s INT DEFAULT NULL, geometry LONGTEXT DEFAULT NULL, fetched_at DATETIME NOT NULL, UNIQUE INDEX uniq_route_cache_key_hash (key_hash), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE route_cache');
    }
}
