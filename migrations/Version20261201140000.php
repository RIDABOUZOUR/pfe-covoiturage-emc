<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-12 : date et motif de l\'annulation d\'un trajet';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE trip ADD cancelled_at DATETIME DEFAULT NULL, ADD cancellation_reason VARCHAR(300) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE trip DROP cancelled_at, DROP cancellation_reason');
    }
}
