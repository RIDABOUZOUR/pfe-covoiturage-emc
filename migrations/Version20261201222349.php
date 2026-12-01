<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201222349 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-27 : résultats conservés des recherches Nominatim, trouvés ou non';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE geocode_cache (id BIGINT AUTO_INCREMENT NOT NULL, query_hash CHAR(64) NOT NULL, query VARCHAR(255) NOT NULL, lat NUMERIC(9, 6) DEFAULT NULL, lng NUMERIC(9, 6) DEFAULT NULL, display_name VARCHAR(255) DEFAULT NULL, fetched_at DATETIME NOT NULL, UNIQUE INDEX uniq_geocode_cache_query_hash (query_hash), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE geocode_cache');
    }
}
