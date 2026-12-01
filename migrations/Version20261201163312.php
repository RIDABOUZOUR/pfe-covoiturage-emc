<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201163312 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-13 : index de recherche des montées par ville et horaire';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX idx_trip_stop_city_departure ON trip_stop (city_id, departure_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_trip_stop_city_departure ON trip_stop');
    }
}
