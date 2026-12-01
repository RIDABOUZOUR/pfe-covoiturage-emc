<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-09 : prix d\'un tronçon plafonné à 2 000 DH par place';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE trip_segment DROP CHECK chk_segment_price');
        $this->addSql('ALTER TABLE trip_segment ADD CONSTRAINT chk_segment_price CHECK (price_cents BETWEEN 1 AND 200000)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE trip_segment DROP CHECK chk_segment_price');
        $this->addSql('ALTER TABLE trip_segment ADD CONSTRAINT chk_segment_price CHECK (price_cents > 0)');
    }
}
